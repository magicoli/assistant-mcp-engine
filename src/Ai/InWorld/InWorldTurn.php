<?php

namespace Magicoli\AssistantMcpEngine\Ai\InWorld;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Ai\Models\ConversationMessage;
use Laravel\Ai\Responses\AgentResponse;
use Magicoli\AssistantMcpEngine\Ai\Agents\PersonalAssistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatarConversation;
use Magicoli\AssistantMcpEngine\Models\AssistantChat;
use Magicoli\AssistantMcpEngine\Support\Ai\ClassifyAiException;
use Magicoli\AssistantMcpEngine\Support\Ai\ConversationCompactor;
use Magicoli\AssistantMcpEngine\Support\Ai\ResolveAiModel;
use Magicoli\AssistantMcpEngine\Support\WebFetchAccess;
use Throwable;

/**
 * Answers one in-world message within the request: the agent runs on the stored conversation of the
 * message's key, in bounded time (see TurnClock), one turn at a time per conversation.
 */
class InWorldTurn
{
    /** Connector tools that send text in-world: a reply they already sent is not sent twice. */
    private const SENDING_TOOLS = ['chat', 'chat_whisper', 'chat_shout', 'send_instant_message', 'group_chat_send'];

    /** The HTTP factory the cutoff is registered on: a new application has a new factory. */
    private static ?int $cutoffFactory = null;

    /**
     * @return array{reply: string, status: string, conversation_id: ?string, elapsed_ms: int}
     */
    public function handle(InWorldMessage $message): array
    {
        $clock = TurnClock::start();
        app()->instance(TurnClock::class, $clock);
        self::registerHttpCutoff();

        try {
            $conversation = $message->avatar->conversations()->firstOrCreate(['key' => $message->key]);
            $this->noteHandlerLinks($conversation, $message);
            $lock = Cache::lock("assistant-avatar-conversation:{$conversation->getKey()}", $this->lockSeconds());

            if (! $this->acquire($lock, $clock)) {
                $this->hold($conversation, $message);

                return $this->result('', 'busy', $conversation, $clock);
            }

            try {
                return $this->run($conversation->refresh(), $message, $clock);
            } finally {
                $lock->release();
            }
        } finally {
            app()->forgetInstance(TurnClock::class);
        }
    }

    /**
     * @return array{reply: string, status: string, conversation_id: ?string, elapsed_ms: int}
     */
    private function run(AssistantAvatarConversation $conversation, InWorldMessage $message, TurnClock $clock): array
    {
        $avatar = $message->avatar;
        $assistant = $avatar->assistant;
        $owner = $assistant->owner;
        // The owner's language for the owner; a visitor's is not known.
        $locale = $message->fromHandler ? $owner?->locale : null;
        $providers = ResolveAiModel::chain($owner, $assistant);

        // The handler's IMs continue the owner's main thread; anyone else's, and local chat, their own conversation.
        $thread = $message->fromHandler && $message->channel === 'im' ? AssistantChat::between($owner, $assistant) : null;
        $holder = $thread ?? $conversation;
        $participant = $thread ?? $avatar;
        $conversationId = $thread ? $thread->mainConversationId() : $conversation->conversation_id;

        $held = $conversation->pending ?? [];
        $conversation->update(['pending' => null]);

        ConversationCompactor::compact($holder, $conversationId, $providers);

        // A title per in-world conversation is never shown, and would cost one more model call.
        config(['ai.conversations.generate_title' => false]);

        $agent = (new PersonalAssistant($owner, $assistant, $message, $holder->summary, $holder->summarized_until))
            ->allowWebFetchOn($conversation->web_fetch_domains ?? [], array_keys($providers));

        if ($thread) {
            $agent->inMainThread();
        }

        $conversationId
            ? $agent->continue($conversationId, as: $participant)
            : $agent->forParticipant($participant);

        $prompt = $this->promptText($held, $message);
        $startedAt = now()->startOfSecond();

        try {
            $response = $agent->prompt(
                $prompt,
                provider: $providers,
                timeout: (int) config('assistant-mcp-engine.in_world.model_timeout', 30),
            );
        } catch (OutOfTime) {
            $this->keep($conversation, $thread, $participant, $message, $held, $prompt, $startedAt);

            return $this->result(__('avatars.in_world.out_of_time', locale: $locale), 'timeout', $conversation, $clock);
        } catch (Throwable $exception) {
            report($exception);
            $this->logProviderAnswer($exception);
            $this->keep($conversation, $thread, $participant, $message, $held, $prompt, $startedAt);

            $reason = $message->fromHandler ? ClassifyAiException::reason($exception) : null;

            return $this->result(__($reason ? "avatars.in_world.failed_{$reason}" : 'avatars.in_world.failed', locale: $locale), 'failed', $conversation, $clock);
        }

        $conversation->update(['conversation_id' => $agent->currentConversation()]);
        $thread?->adopt($agent->currentConversation());

        $reply = $this->alreadySent($response) ? '' : InWorldMessage::withoutHeader((string) $response->text);

        return $this->result($reply, $clock->toolsClosed() ? 'late' : 'ok', $conversation, $clock);
    }

    /** The model provider's own answer to a failed request, which the exception's message cuts short. */
    private function logProviderAnswer(Throwable $exception): void
    {
        $response = $exception instanceof RequestException ? $exception->response : ($exception->response ?? null);

        if ($response instanceof Response) {
            Log::error('The model provider refused an in-world turn.', ['status' => $response->status(), 'answer' => Str::limit($response->body(), 2000)]);
        }
    }

    private function lockSeconds(): int
    {
        return (int) config('assistant-mcp-engine.in_world.answer_by', 145)
            + (int) config('assistant-mcp-engine.in_world.model_timeout', 30) + 10;
    }

    /** Waits for the conversation's running turn, at most half the time left for tools. */
    private function acquire(Lock $lock, TurnClock $clock): bool
    {
        $wait = intdiv($clock->secondsUntilToolsClose(), 2);

        if ($wait < 1) {
            return (bool) $lock->get();
        }

        try {
            return (bool) $lock->block($wait);
        } catch (LockTimeoutException) {
            return false;
        }
    }

    /**
     * After a failed turn: a turn that made steps is stored with its message, as failed, and the
     * conversation goes on from it; otherwise the message is held for the next turn.
     *
     * @param  array<int, string>  $held  messages held before this one
     */
    private function keep(AssistantAvatarConversation $conversation, ?AssistantChat $thread, Model $participant, InWorldMessage $message, array $held, string $prompt, CarbonInterface $startedAt): void
    {
        $stored = ConversationMessage::query()
            ->where('role', 'user')
            ->where('content', $prompt)
            ->where('participant_type', $participant->getMorphClass())
            ->where('participant_id', $participant->getKey())
            ->where('created_at', '>=', $startedAt)
            ->latest('id')
            ->first();

        if ($stored) {
            $conversation->update(['conversation_id' => $stored->conversation_id]);
            $thread?->adopt($stored->conversation_id);

            return;
        }

        $this->hold($conversation, $message, $held);
    }

    /** Keeps the domains of the links the handler wrote, for this turn and the next ones. */
    private function noteHandlerLinks(AssistantAvatarConversation $conversation, InWorldMessage $message): void
    {
        $domains = $message->fromHandler ? WebFetchAccess::domains([$message->text]) : [];

        if ($domains === []) {
            return;
        }

        DB::transaction(function () use ($conversation, $domains): void {
            $row = AssistantAvatarConversation::query()->lockForUpdate()->find($conversation->getKey());
            $row->update(['web_fetch_domains' => array_values(array_unique([...($row->web_fetch_domains ?? []), ...$domains]))]);
        });
    }

    /**
     * Keeps a message for the conversation's next turn, so it is never lost.
     *
     * @param  array<int, string>  $earlier  messages held before this one
     */
    private function hold(AssistantAvatarConversation $conversation, InWorldMessage $message, array $earlier = []): void
    {
        DB::transaction(function () use ($conversation, $message, $earlier): void {
            $row = AssistantAvatarConversation::query()->lockForUpdate()->find($conversation->getKey());
            $row->update(['pending' => [...$earlier, ...($row->pending ?? []), $message->prompt()]]);
        });
    }

    /**
     * @param  array<int, string>  $held
     */
    private function promptText(array $held, InWorldMessage $message): string
    {
        if ($held === []) {
            return $message->prompt();
        }

        return config('prompts.in_world_held')."\n\n".implode("\n\n", $held)."\n\n".config('prompts.in_world_now')."\n\n".$message->prompt();
    }

    /** The reply was already sent in-world, word for word, by one of the turn's own tool calls. */
    private function alreadySent(AgentResponse $response): bool
    {
        $reply = $this->normalize(InWorldMessage::withoutHeader((string) $response->text));

        if ($reply === '') {
            return false;
        }

        return $response->toolCalls->contains(function ($call) use ($reply): bool {
            $name = preg_replace('/^avatar\d+_/', '', (string) $call->name);

            return in_array($name, self::SENDING_TOOLS, true)
                && collect($call->arguments)->contains(fn (mixed $value): bool => is_string($value) && $this->normalize($value) === $reply);
        });
    }

    private function normalize(string $text): string
    {
        return Str::lower(trim(preg_replace('/\s+/u', ' ', str_replace(['%not_for_me%', '%quit%'], '', $text))));
    }

    /**
     * Cuts every outgoing HTTP request once an in-world turn is out of time, so no model step starts
     * after 'answer_by'. Registered once per application; inactive outside a turn.
     */
    private static function registerHttpCutoff(): void
    {
        $factory = spl_object_id(Http::getFacadeRoot());

        if (self::$cutoffFactory === $factory) {
            return;
        }

        Http::globalRequestMiddleware(function ($request) {
            if (app()->bound(TurnClock::class) && app(TurnClock::class)->outOfTime()) {
                throw new OutOfTime('The in-world turn is out of time.');
            }

            return $request;
        });

        self::$cutoffFactory = $factory;
    }

    /**
     * @return array{reply: string, status: string, conversation_id: ?string, elapsed_ms: int}
     */
    private function result(string $reply, string $status, AssistantAvatarConversation $conversation, TurnClock $clock): array
    {
        return [
            'reply' => $reply,
            'status' => $status,
            'conversation_id' => $conversation->conversation_id,
            'elapsed_ms' => (int) round($clock->elapsed() * 1000),
        ];
    }
}
