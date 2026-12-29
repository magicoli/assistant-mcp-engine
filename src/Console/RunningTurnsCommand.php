<?php

namespace Magicoli\AssistantMcpEngine\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Sleep;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatarConversation;
use Magicoli\AssistantMcpEngine\Models\AssistantTask;

/**
 * The in-world turns running now (and the background tasks), and with --wait, waits until no turn runs,
 * at most that many seconds: a deploy calls it before it reloads PHP, so no turn is cut.
 */
class RunningTurnsCommand extends Command
{
    protected $signature = 'assistant:running-turns {--wait=0 : Wait at most this many seconds for the turns to end}';

    protected $description = 'Count the in-world turns running now, and wait for them to end';

    public function handle(): int
    {
        $deadline = now()->addSeconds((int) $this->option('wait'));

        while (true) {
            $turns = $this->running();
            $tasks = AssistantTask::where('status', AssistantTask::RUNNING)->count();
            $this->line("in-world turns running: {$turns}, background tasks running: {$tasks}");

            if ($turns === 0 || now()->greaterThanOrEqualTo($deadline)) {
                return $turns === 0 ? self::SUCCESS : self::FAILURE;
            }

            Sleep::for(3)->seconds();
        }
    }

    /**
     * Turns within a request whose record is fresh enough to still run (older ones were cut and wait for their
     * next turn). Queued turns are left out: their worker ends them on the old release.
     */
    private function running(): int
    {
        $longest = (int) config('assistant-mcp-engine.in_world.answer_by', 145) + (int) config('assistant-mcp-engine.in_world.model_timeout', 30) + 10;

        return AssistantAvatarConversation::whereNotNull('in_flight')->where('updated_at', '>=', now()->subSeconds($longest))->get()
            ->reject(fn (AssistantAvatarConversation $conversation): bool => (bool) ($conversation->in_flight['queued'] ?? false))
            ->count();
    }
}
