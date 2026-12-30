<?php

namespace Magicoli\AssistantMcpEngine\Http\Controllers\Hermes;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\ConversationStore;
use Laravel\Ai\Models\Conversation;
use Magicoli\AssistantMcpEngine\Http\Middleware\HermesAccess;
use Magicoli\AssistantMcpEngine\Jobs\RunChatTurn;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantChat;
use Magicoli\AssistantMcpEngine\Models\AssistantChatRun;
use Magicoli\AssistantMcpEngine\Support\Ai\ChatTranscript;
use Magicoli\AssistantMcpEngine\Support\Ai\ToolRecord;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A chat app (Conduit, through its "Hermes" API server connection) talking to one assistant, under
 * /api/hermes/{assistant}: the person's conversations with the assistant are its sessions (the main thread
 * included, the same ones the web chat and Talk show), and a message is a run on the queue whose events the
 * app reads as a stream (see RunChatTurn). Text only: images, jobs, skills, toolsets and approvals are
 * announced as unavailable.
 */
class HermesController
{
    /** Seconds an event stream stays open; the app then reads the rest again or asks for the run. */
    private const STREAM_FOR = 150;

    /** Characters of a client's history that seed a new conversation, at most. */
    private const SEED_CHARACTERS = 8000;

    public function health(): JsonResponse
    {
        return response()->json(['status' => 'ok']);
    }

    public function capabilities(Assistant $assistant): JsonResponse
    {
        return response()->json([
            'object' => 'hermes.api_server.capabilities',
            'platform' => 'pamcp',
            'model' => $assistant->name,
            'auth' => ['type' => 'bearer', 'required' => true],
            'features' => [
                'run_submission' => true, 'run_status' => true, 'run_events_sse' => true, 'run_stop' => true,
                'session_resources' => true,
                'responses_api' => false, 'responses_streaming' => false,
                'run_approval_response' => false, 'skills_api' => false, 'toolsets' => false, 'jobs' => false,
            ],
        ]);
    }

    /** Neither toolsets nor skills are listed: the app hides them (see capabilities()). */
    public function emptyList(): JsonResponse
    {
        return response()->json(['data' => []]);
    }

    public function models(Assistant $assistant): JsonResponse
    {
        return response()->json(['object' => 'list', 'data' => [['id' => $assistant->name, 'object' => 'model', 'owned_by' => 'pamcp']]]);
    }

    public function sessions(Request $request, Assistant $assistant): JsonResponse
    {
        $chat = AssistantChat::between($request->user(), $assistant);
        $main = $chat->mainConversationId();

        $rows = DB::table(self::conversations())
            ->where('participant_type', $chat->getMorphClass())->where('participant_id', $chat->getKey())
            ->orderByDesc('updated_at')->limit(200)->get(['id', 'title', 'created_at', 'updated_at'])
            ->map(fn (object $row): array => self::sessionRow($row, $main));

        return response()->json(['sessions' => $rows->values()->all()]);
    }

    public function createSession(Request $request, Assistant $assistant): JsonResponse
    {
        $chat = AssistantChat::between($request->user(), $assistant);
        $title = Str::limit(trim((string) $request->input('title', '')), 100, '') ?: __('chat.new_conversation', locale: $request->user()->locale);
        $id = app(ConversationStore::class)->storeConversation(Conversation::participantType($chat), Conversation::participantKey($chat), $title);

        return response()->json(['object' => 'hermes.session', 'session' => self::sessionRow(self::conversation($id), $chat->mainConversationId())], 201);
    }

    public function session(Request $request, Assistant $assistant, string $session): Response
    {
        $chat = $this->ownedChat($request, $assistant, $session);

        return $chat ? response()->json(['session' => self::sessionRow(self::conversation($session), $chat->mainConversationId())]) : self::notFound();
    }

    public function updateSession(Request $request, Assistant $assistant, string $session): Response
    {
        $chat = $this->ownedChat($request, $assistant, $session);

        if (! $chat) {
            return self::notFound();
        }

        // Pinned, archived, hidden and unread are the app's own: kept on the phone, nothing changes here.
        if (filled($title = trim((string) $request->input('title', '')))) {
            DB::table(self::conversations())->where('id', $session)->update(['title' => Str::limit($title, 100, ''), 'updated_at' => now()]);
        }

        return response()->json(['session' => self::sessionRow(self::conversation($session), $chat->mainConversationId())]);
    }

    /** A topic goes, with its messages; the main thread never does (the web chat cannot remove it either). */
    public function deleteSession(Request $request, Assistant $assistant, string $session): Response
    {
        $chat = $this->ownedChat($request, $assistant, $session);

        if (! $chat) {
            return self::notFound();
        }

        if ($session === $chat->mainConversationId()) {
            return HermesAccess::error(403, 'permission_denied', __('chat.app_main_thread_kept', locale: $request->user()->locale));
        }

        DB::transaction(function () use ($session): void {
            DB::table(config('ai.conversations.tables.messages', 'agent_conversation_messages'))->where('conversation_id', $session)->delete();
            DB::table(self::conversations())->where('id', $session)->delete();
        });

        return response()->json(['deleted' => true]);
    }

    public function messages(Request $request, Assistant $assistant, string $session): Response
    {
        if (! $this->ownedChat($request, $assistant, $session)) {
            return self::notFound();
        }

        $messages = collect(ChatTranscript::of($session))
            ->reject(fn (array $entry): bool => $entry['role'] === 'note')
            ->map(fn (array $entry): array => [
                'id' => $entry['id'],
                'role' => $entry['role'],
                'content' => $entry['role'] === 'assistant' ? ToolRecord::strip($entry['content']) : $entry['content'],
                'created_at' => Carbon::parse($entry['created_at'])->toIso8601String(),
            ])
            ->filter(fn (array $message): bool => trim($message['content']) !== '')
            ->values();

        return response()->json(['messages' => $messages->all()]);
    }

    public function startRun(Request $request, Assistant $assistant): Response
    {
        $data = $request->validate([
            'input' => ['required', 'string', 'max:20000'],
            'session_id' => ['nullable', 'string', 'max:64'],
            'conversation_history' => ['sometimes', 'array', 'max:200'],
        ]);
        $session = $data['session_id'] ?? null;
        $chat = AssistantChat::between($request->user(), $assistant);

        if ($session !== null && ! $chat->owns($session)) {
            return self::notFound();
        }

        $prompt = self::seeded($data['input'], $session, (array) ($data['conversation_history'] ?? []), $request->user()->locale);
        $run = AssistantChatRun::start($chat, $session);
        RunChatTurn::dispatch($run->getKey(), $prompt);

        return response()->json(['run_id' => $run->getKey(), 'status' => 'started'], 202);
    }

    public function run(Request $request, Assistant $assistant, string $run): Response
    {
        $found = $this->ownedRun($request, $assistant, $run);

        return $found ? response()->json(self::runRow($found)) : self::notFound();
    }

    public function stopRun(Request $request, Assistant $assistant, string $run): Response
    {
        $found = $this->ownedRun($request, $assistant, $run);

        if (! $found) {
            return self::notFound();
        }

        if ($found->active()) {
            $found->update(['status' => 'stopping']);
        }

        return response()->json(['run_id' => $found->getKey(), 'status' => $found->status]);
    }

    /**
     * The run's events as a stream, from the start or after Last-Event-ID, until it ends or for STREAM_FOR
     * seconds; a typed heartbeat keeps a long tool from looking like a dead stream.
     */
    public function events(Request $request, Assistant $assistant, string $run): Response
    {
        $found = $this->ownedRun($request, $assistant, $run);

        if (! $found) {
            return self::notFound();
        }

        $after = (int) ($request->header('Last-Event-ID') ?? $request->query('after', 0));

        return new StreamedResponse(function () use ($found, $after): void {
            $until = microtime(true) + self::STREAM_FOR;
            $beat = microtime(true);

            while (microtime(true) < $until && ! connection_aborted()) {
                $events = $found->eventsAfter($after);

                // Ended, and nothing left to read again: the stream ends too.
                if ($events === [] && ! $found->fresh()?->active()) {
                    return;
                }

                foreach ($events as $event) {
                    echo "id: {$event->seq}\nevent: {$event->event}\ndata: {$event->data}\n\n";
                    $after = $event->seq;

                    if (in_array($event->event, ['run.completed', 'run.failed', 'run.cancelled'], true)) {
                        self::flush();

                        return;
                    }
                }

                if (microtime(true) - $beat >= 30) {
                    echo "event: run.heartbeat\ndata: ".json_encode(['event' => 'run.heartbeat', 'run_id' => $found->getKey()])."\n\n";
                    $beat = microtime(true);
                }

                self::flush();
                usleep(300_000);
            }
        }, 200, ['Content-Type' => 'text/event-stream', 'Cache-Control' => 'no-cache', 'X-Accel-Buffering' => 'no']);
    }

    /** Images come in a later step: the app is told plainly, never left waiting. */
    public function responses(Request $request): Response
    {
        return HermesAccess::error(400, 'unsupported_content_type', __('chat.app_no_images', locale: $request->user()->locale));
    }

    private function ownedChat(Request $request, Assistant $assistant, string $session): ?AssistantChat
    {
        $chat = AssistantChat::between($request->user(), $assistant);

        return $chat->owns($session) ? $chat : null;
    }

    private function ownedRun(Request $request, Assistant $assistant, string $run): ?AssistantChatRun
    {
        return AssistantChatRun::query()->whereKey($run)
            ->where('assistant_chat_id', AssistantChat::between($request->user(), $assistant)->getKey())->first();
    }

    /**
     * The message, after what the app showed of a conversation it starts here (an edit, a regenerated answer):
     * only the people's and the assistant's words, the latest ones, bounded. A conversation PamCP already holds
     * keeps its own history.
     *
     * @param  array<int, mixed>  $history
     */
    private static function seeded(string $input, ?string $session, array $history, ?string $locale): string
    {
        if ($session !== null && ChatTranscript::of($session) !== []) {
            return $input;
        }

        $lines = collect($history)
            ->filter(fn (mixed $entry): bool => is_array($entry) && in_array($entry['role'] ?? null, ['user', 'assistant'], true) && is_string($entry['content'] ?? null))
            ->map(fn (array $entry): string => ($entry['role'] === 'user' ? 'Person' : 'You').': '.trim($entry['content']))
            ->reverse()
            ->reduce(function (array $kept, string $line): array {
                $size = array_sum(array_map('mb_strlen', $kept));

                return $size + mb_strlen($line) > self::SEED_CHARACTERS ? $kept : [$line, ...$kept];
            }, []);

        return $lines === [] ? $input : strtr((string) config('prompts.chat_app_seed'), [':history' => implode("\n", $lines)])."\n\n".$input;
    }

    /** @return array<string, mixed> */
    private static function runRow(AssistantChatRun $run): array
    {
        return array_filter(['run_id' => $run->getKey(), 'status' => $run->status, 'output' => $run->output, 'error' => $run->error, 'session_id' => $run->conversation_id], fn (mixed $value): bool => $value !== null);
    }

    /** @return array<string, mixed> */
    private static function sessionRow(object $row, ?string $main): array
    {
        return [
            'id' => $row->id,
            'title' => $row->title,
            'source' => 'api_server',
            'last_active' => Carbon::parse($row->updated_at ?? $row->created_at)->toIso8601String(),
            'started_at' => Carbon::parse($row->created_at)->toIso8601String(),
            // The main thread stays on top of the list.
            'pinned' => $row->id === $main,
        ];
    }

    private static function conversation(string $id): object
    {
        return DB::table(self::conversations())->where('id', $id)->first(['id', 'title', 'created_at', 'updated_at']);
    }

    private static function conversations(): string
    {
        return config('ai.conversations.tables.conversations', 'agent_conversations');
    }

    private static function notFound(): Response
    {
        return HermesAccess::error(404, 'not_found', 'No such conversation here.');
    }

    private static function flush(): void
    {
        if (ob_get_level() > 0) {
            ob_flush();
        }

        flush();
    }
}
