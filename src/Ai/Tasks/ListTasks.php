<?php

namespace Magicoli\AssistantMcpEngine\Ai\Tasks;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantTask;
use Stringable;

/** The assistant's latest background tasks, with their state and report. */
class ListTasks implements Tool
{
    public function __construct(protected Assistant $assistant) {}

    public function name(): string
    {
        return 'list_tasks';
    }

    public function description(): Stringable|string
    {
        return config('prompts.task_tools.list_tasks');
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    public function handle(Request $request): Stringable|string
    {
        $tasks = $this->assistant->tasks()->latest('id')->limit(5)->get();

        if ($tasks->isEmpty()) {
            return 'No task yet.';
        }

        return $tasks->map(fn (AssistantTask $task): string => "#{$task->id}".($task->kind ? " ({$task->kind})" : '')." {$task->status}".($task->model ? ", on {$task->model}" : '')
            .($task->started_at ? ', started '.$task->started_at->diffForHumans() : '')
            ." — brief: ".str($task->brief)->limit(160)
            .($task->report ? "\n  report: ".str($task->report)->limit(600) : ''))
            ->implode("\n");
    }
}
