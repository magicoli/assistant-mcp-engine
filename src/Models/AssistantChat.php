<?php

namespace Magicoli\AssistantMcpEngine\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Concerns\HasConversations;
use Laravel\Ai\Contracts\ConversationStore;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Models\Concerns\KeepsWebFetchDomains;

/**
 * One user talking with one assistant: the participant their chat conversations are stored under, so
 * that no assistant ever gets what was said with another one. Its main thread is the conversation
 * every channel of the person continues (the web chat, Talk, their avatar's IMs in-world); a new
 * conversation started on the web is a topic of its own.
 */
class AssistantChat extends Model
{
    use HasConversations, KeepsWebFetchDomains;

    protected $fillable = ['user_id', 'assistant_id', 'main_conversation_id', 'summary', 'summarized_until', 'web_fetch_domains'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['web_fetch_domains' => 'array'];
    }

    public static function between(AssistantUser $user, Assistant $assistant): self
    {
        return static::firstOrCreate(['user_id' => $user->getAuthIdentifier(), 'assistant_id' => $assistant->getKey()]);
    }

    /** config('auth.providers.users.model'): the engine doesn't own the app's own User model. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(config('auth.providers.users.model'), 'user_id');
    }

    public function assistant(): BelongsTo
    {
        return $this->belongsTo(Assistant::class);
    }

    /**
     * The main thread: once set, it stays while it is the person's own with this assistant; until
     * then, the conversation last continued, if any.
     */
    public function mainConversationId(): ?string
    {
        if ($this->main_conversation_id && $this->owns($this->main_conversation_id)) {
            return $this->main_conversation_id;
        }

        $latest = DB::table(config('ai.conversations.tables.conversations', 'agent_conversations'))
            ->where('participant_type', $this->getMorphClass())
            ->where('participant_id', $this->getKey())
            ->orderByDesc('updated_at')
            ->value('id');

        $this->update(['main_conversation_id' => $latest]);

        return $latest;
    }

    /** Makes the conversation the main thread, unless there already is one. */
    public function adopt(?string $conversationId): void
    {
        if ($conversationId && ! $this->main_conversation_id) {
            $this->update(['main_conversation_id' => $conversationId]);
        }
    }

    public function owns(string $conversationId): bool
    {
        return app(ConversationStore::class)
            ->conversationBelongsTo($conversationId, $this->getMorphClass(), $this->getKey());
    }
}
