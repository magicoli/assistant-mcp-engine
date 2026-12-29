<?php

namespace Magicoli\AssistantMcpEngine\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Magicoli\AssistantMcpEngine\Ai\InWorld\InWorldMessage;

/**
 * One in-world message handed over by a connector to be answered on the queue (delivery "push"), and the
 * lines that go back to it: queued, then held while its conversation runs another turn, running, done or
 * failed. A held message is answered by the next turn of its conversation, with the others held with it.
 */
class AssistantInWorldTurn extends Model
{
    use HasUlids;

    public const QUEUED = 'queued';

    public const HELD = 'held';

    public const RUNNING = 'running';

    public const DONE = 'done';

    public const FAILED = 'failed';

    protected $fillable = ['assistant_avatar_conversation_id', 'message_id', 'message', 'status', 'answered_by', 'outputs'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['message' => 'array', 'outputs' => 'array'];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AssistantAvatarConversation::class, 'assistant_avatar_conversation_id');
    }

    /** The message as the turn reads it. */
    public function inWorldMessage(): InWorldMessage
    {
        return InWorldMessage::fromPayload($this->conversation->avatar, $this->message);
    }
}
