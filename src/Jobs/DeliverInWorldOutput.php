<?php

namespace Magicoli\AssistantMcpEngine\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Magicoli\AssistantMcpEngine\Ai\InWorld\TurnOutput;
use Magicoli\AssistantMcpEngine\Models\AssistantInWorldTurn;

/** Sends again the lines of a queued in-world turn its connector did not take (see TurnOutput). */
class DeliverInWorldOutput implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public string $turnId) {}

    public function handle(): void
    {
        $turn = AssistantInWorldTurn::find($this->turnId);
        Cache::forget("assistant-in-world-delivery:{$this->turnId}");

        // A line that does not go yet comes back as another job (see TurnOutput::later()).
        if ($turn) {
            TurnOutput::deliver($turn);
        }
    }
}
