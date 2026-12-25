<?php

namespace Magicoli\AssistantMcpEngine\Ai\Tasks;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantTask;
use Stringable;

/** Stops one of the assistant's open background tasks: it stops at its next model or tool call. */
class CancelTask implements Tool
{
    public function __construct(protected Assistant $assistant) {}

    public function name(): string
    {
        return 'cancel_task';
    }

    public function description(): Stringable|string
    {
        return config('prompts.task_tools.cancel_task');
    }

    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->integer()->description('The task number, from list_tasks.')->required()];
    }

    public function handle(Request $request): Stringable|string
    {
        $task = $this->assistant->tasks()->find($request->integer('id'));

        if (! $task || ! $task->isOpen()) {
            return $task ? "Task #{$task->id} is already {$task->status}." : 'No such task.';
        }

        $task->update(['status' => AssistantTask::CANCELLED, 'finished_at' => now()]);

        return "Task #{$task->id} cancelled: it stops at its next step.";
    }
}
