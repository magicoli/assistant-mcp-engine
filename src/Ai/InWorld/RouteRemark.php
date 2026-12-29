<?php

namespace Magicoli\AssistantMcpEngine\Ai\InWorld;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Magicoli\AssistantMcpEngine\Ai\Agents\PersonalAssistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatarConversation;
use Magicoli\AssistantMcpEngine\Models\AssistantChat;
use Magicoli\AssistantMcpEngine\Support\Ai\ModelScope;
use Magicoli\AssistantMcpEngine\Support\Ai\ResolveAiModel;
use Throwable;

/**
 * A remark on the way: a connector note along a route_walk gives the avatar one chance to say a line,
 * as itself, with its whole thread read but nothing stored. One model step, no tools, its main model
 * only; dropped when a person's message is being answered, or when it comes back after a newer note
 * of the same walk or after its arrival. The arrival turn stores the walk and its remarks in one note.
 */
class RouteRemark
{
    /**
     * @return array{reply: string, status: string, conversation_id: ?string, elapsed_ms: int}
     */
    public function handle(InWorldMessage $message): array
    {
        $started = microtime(true);
        $conversation = $message->avatar->conversations()->firstOrCreate(['key' => $message->key]);
        $walk = (string) $message->route['walk'];
        $seq = (int) ($message->route['seq'] ?? 0);
        $state = self::state($conversation, $walk);

        if ($state['done'] || $seq <= $state['seq'] || self::busy($conversation)) {
            return $this->result('', 'skipped', $conversation, $started);
        }

        self::save($conversation, $walk, [...$state, 'seq' => $seq]);

        $reply = $this->remark($conversation, $message, $state['remarks']);
        $state = self::state($conversation, $walk);

        // A person spoke meanwhile, or a newer note or the arrival came first: this remark is stale.
        if ($reply === null || $state['done'] || $state['seq'] !== $seq || self::busy($conversation)) {
            return $this->result('', 'skipped', $conversation, $started);
        }

        $reply = trim(str_replace(['%not_for_me%', '%quit%'], '', $reply));

        if ($reply !== '') {
            self::save($conversation, $walk, [...$state, 'remarks' => [...$state['remarks'], $reply]]);
        }

        return $this->result($reply, 'ok', $conversation, $started);
    }

    /** The walk's one line for the arrival turn's stored note, and the walk marked as over. */
    public static function finish(AssistantAvatarConversation $conversation, InWorldMessage $message): string
    {
        $walk = (string) $message->route['walk'];
        $state = self::state($conversation, $walk);
        self::save($conversation, $walk, [...$state, 'done' => true]);

        $words = [
            'from' => $message->route['from'] ?? '?',
            'to' => $message->route['to'] ?? '?',
            'metres' => $message->route['done_m'] ?? '?',
        ];

        return ($state['remarks'] === []
            ? __(config('prompts.route_recap_silent'), $words)
            : __(config('prompts.route_recap'), [...$words, 'remarks' => '« '.implode(' » « ', $state['remarks']).' »']))."\n\n";
    }

    /** @param  list<string>  $earlier */
    private function remark(AssistantAvatarConversation $conversation, InWorldMessage $message, array $earlier): ?string
    {
        $avatar = $message->avatar;
        $assistant = $avatar->assistant;
        $owner = $assistant->owner;
        $thread = $message->fromHandler && $message->channel === 'im' ? AssistantChat::between($owner, $assistant) : null;
        $holder = $thread ?? $conversation;
        $conversationId = $thread ? $thread->mainConversationId() : $conversation->conversation_id;
        // Never the fallback: a remark too late is no remark.
        $providers = array_slice(ResolveAiModel::chain($owner, $assistant, scope: ModelScope::InWorld), 0, 1, true);

        if (! $conversationId || $providers === []) {
            return null;
        }

        $agent = (new PersonalAssistant($owner, $assistant, $message, $holder->summary, $holder->summarized_until))
            ->asRemark()
            ->withRowLimits(ResolveAiModel::limits($assistant, ModelScope::InWorld))
            // Read, never stored: continuing without a participant keeps the thread as it is.
            ->continue($conversationId);

        if ($thread) {
            $agent->inMainThread();
        }

        $prompt = __(config('prompts.route_remark'), [
            'earlier' => $earlier === [] ? '' : __(config('prompts.route_remark_earlier'), ['remarks' => '« '.implode(' » « ', $earlier).' »']),
        ])."\n\n".$message->prompt();

        try {
            $response = $agent->prompt($prompt, provider: $providers, timeout: (int) config('assistant-mcp-engine.in_world.remark_timeout', 20));
            // Not stored in any conversation: its cost is only seen here.
            Log::info('A remark on the way.', ['conversation' => $conversation->getKey(), 'usage' => $response->usage->toArray()]);

            return InWorldMessage::withoutHeader($response->text);
        } catch (Throwable $exception) {
            Log::info('A remark on the way was skipped.', ['conversation' => $conversation->getKey(), 'answer' => $exception->getMessage()]);

            return null;
        }
    }

    /** A turn of this conversation is running: what a person says goes first. */
    private static function busy(AssistantAvatarConversation $conversation): bool
    {
        if ($conversation->claimed()) {
            return true;
        }

        $lock = Cache::lock("assistant-avatar-conversation:{$conversation->getKey()}", 1);

        if (! $lock->get()) {
            return true;
        }

        $lock->release();

        return false;
    }

    /** @return array{seq: int, done: bool, remarks: list<string>} */
    private static function state(AssistantAvatarConversation $conversation, string $walk): array
    {
        return Cache::get(self::key($conversation, $walk)) ?? ['seq' => -1, 'done' => false, 'remarks' => []];
    }

    private static function save(AssistantAvatarConversation $conversation, string $walk, array $state): void
    {
        Cache::put(self::key($conversation, $walk), $state, now()->addHours(3));
    }

    private static function key(AssistantAvatarConversation $conversation, string $walk): string
    {
        return "assistant-route:{$conversation->getKey()}:".sha1($walk);
    }

    /**
     * @return array{reply: string, status: string, conversation_id: ?string, elapsed_ms: int}
     */
    private function result(string $reply, string $status, AssistantAvatarConversation $conversation, float $started): array
    {
        return [
            'reply' => $reply,
            'status' => $status,
            'conversation_id' => $conversation->conversation_id,
            'elapsed_ms' => (int) round((microtime(true) - $started) * 1000),
        ];
    }
}
