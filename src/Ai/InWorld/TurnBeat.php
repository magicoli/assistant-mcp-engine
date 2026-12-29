<?php

namespace Magicoli\AssistantMcpEngine\Ai\InWorld;

use Laravel\Ai\Events\StepCompleted;
use Laravel\Ai\Events\ToolInvoked;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatarConversation;

/**
 * Keeps a queued turn's hold on its conversation alive: each model step and each tool call is a sign of
 * life. A turn whose worker died gives none, and its conversation is free again 'in_world.queued.stale_after'
 * seconds later. Bound in the container for the turn only.
 */
final class TurnBeat
{
    private int $last = 0;

    public function __construct(private readonly AssistantAvatarConversation $conversation, private readonly string $owner) {}

    /** Listens to every step and tool call of the application: inactive outside a queued turn. */
    public static function listen(StepCompleted|ToolInvoked $event): void
    {
        if (app()->bound(self::class)) {
            app(self::class)->beat();
        }
    }

    /** At most one write every few seconds. */
    public function beat(): void
    {
        if (time() - $this->last >= 5) {
            $this->last = time();
            $this->conversation->beat($this->owner);
        }
    }
}
