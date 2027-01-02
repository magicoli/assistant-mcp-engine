<?php

namespace Magicoli\AssistantMcpEngine\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Magicoli\AssistantMcpEngine\Models\AssistantGrid;
use Throwable;

/** Reads from a grid what its notices could not say (see AssistantGrid::sync()). Tried once: the next one comes within the hour. */
class SyncGrid implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $gridId) {}

    public function handle(): void
    {
        try {
            AssistantGrid::find($this->gridId)?->sync();
        } catch (Throwable $exception) {
            Log::warning('The do-not-follow list of a grid could not be read.', ['grid' => $this->gridId, 'message' => $exception->getMessage()]);
        }
    }
}
