<?php

namespace Magicoli\AssistantMcpEngine\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A Nextcloud Talk conversation (its token) and the assistant's conversation it continues.
 */
#[Fillable(['assistant_id', 'token', 'conversation_id'])]
class AssistantTalkConversation extends Model
{
    protected $table = 'talk_conversations';

    public function assistant(): BelongsTo
    {
        return $this->belongsTo(Assistant::class);
    }
}
