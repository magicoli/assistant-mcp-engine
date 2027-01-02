<?php

namespace Magicoli\AssistantMcpEngine\Jobs;

use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Log;
use Magicoli\AssistantMcpEngine\Models\AssistantGrid;
use Magicoli\AssistantMcpEngine\Models\AssistantIgnoredPerson;

/**
 * Passes on to a grid what someone asked one of our assistants, for the other AIs of the grid: to forget them, or
 * to ignore them too. Only what the person asked here, never what a grid said. A grid that does not answer is
 * asked again for three days.
 */
class TellGrid implements ShouldQueue
{
    use Queueable;

    public int $tries = 0;

    public function __construct(public int $gridId, public string $personId, public bool $ignore, public string $scope = AssistantIgnoredPerson::SERVER) {}

    public function retryUntil(): DateTimeInterface
    {
        return now()->addDays(3);
    }

    public function handle(): void
    {
        $grid = AssistantGrid::find($this->gridId);

        if (! $grid) {
            return;
        }

        try {
            $answer = $grid->api()->asJson()->post($this->ignore ? 'do-not-follow' : 'do-not-follow/erasures', ['data' => ['type' => 'do-not-follow', 'attributes' => ['avatar' => $this->personId, 'scope' => $this->scope]]]);
        } catch (ConnectionException) {
            $answer = null;
        }

        if ($answer?->successful()) {
            if ($this->ignore) {
                AssistantIgnoredPerson::query()->where('person_id', strtolower($this->personId))->whereNull('grid_id')->update(['grid_id' => $grid->getKey()]);
            }

            return;
        }

        if ($answer === null || $answer->serverError() || in_array($answer->status(), [401, 403, 408, 429], true)) {
            Log::info('A grid did not take what someone asked.', ['grid' => $grid->slug, 'status' => $answer?->status(), 'attempt' => $this->attempts()]);
            $this->release(min(3600, 30 * 2 ** min(7, $this->attempts())));

            return;
        }

        Log::warning('A grid refused what someone asked.', ['grid' => $grid->slug, 'status' => $answer->status()]);
    }
}
