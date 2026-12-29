<?php

namespace Magicoli\AssistantMcpEngine\Console;

use Illuminate\Console\Command;
use Magicoli\AssistantMcpEngine\Jobs\RunInWorldTurn;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatarConversation;
use Magicoli\AssistantMcpEngine\Models\AssistantInWorldTurn;

/**
 * Starts again the queued in-world messages left waiting by a worker that died: held or running in a
 * conversation that no live turn holds. Their new job goes on from what the dead one did (see InFlight).
 * A deploy runs it once the workers restarted.
 */
class InWorldRecoverCommand extends Command
{
    protected $signature = 'assistant:in-world-recover';

    protected $description = 'Start again the queued in-world messages a dead worker left waiting';

    public function handle(): int
    {
        $started = AssistantInWorldTurn::query()
            ->whereIn('status', [AssistantInWorldTurn::HELD, AssistantInWorldTurn::RUNNING])
            ->where('updated_at', '<', now()->subMinute())
            ->get()
            ->groupBy('assistant_avatar_conversation_id')
            ->reject(fn ($turns): bool => (bool) AssistantAvatarConversation::find($turns->first()->assistant_avatar_conversation_id)?->claimed())
            ->each(fn ($turns) => RunInWorldTurn::dispatch($turns->first()->getKey()))
            ->count();

        $this->line("in-world conversations started again: {$started}");

        return self::SUCCESS;
    }
}
