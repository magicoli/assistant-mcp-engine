<?php

namespace Magicoli\AssistantMcpEngine\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One in-world conversation of an avatar (local chat, an IM with someone, a group), keyed like the
 * connector keys it, pointing to the laravel/ai conversation that stores its messages.
 */
class AssistantAvatarConversation extends Model
{
    protected $fillable = ['assistant_avatar_id', 'key', 'conversation_id', 'summary', 'summarized_until', 'pending', 'web_fetch_domains', 'in_flight'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pending' => 'array',
            'in_flight' => 'array',
            'web_fetch_domains' => 'array',
        ];
    }

    public function avatar(): BelongsTo
    {
        return $this->belongsTo(AssistantAvatar::class, 'assistant_avatar_id');
    }
}
