<?php

namespace Magicoli\AssistantMcpEngine\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Ai\Concerns\HasConversations;
use Laravel\Ai\Contracts\ConversationStore;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;

/**
 * One user talking with one assistant: the participant their chat conversations are stored under, so
 * that no assistant ever gets what was said with another one.
 */
class AssistantChat extends Model
{
    use HasConversations;

    protected $fillable = ['user_id', 'assistant_id'];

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

    public function owns(string $conversationId): bool
    {
        return app(ConversationStore::class)
            ->conversationBelongsTo($conversationId, $this->getMorphClass(), $this->getKey());
    }
}
