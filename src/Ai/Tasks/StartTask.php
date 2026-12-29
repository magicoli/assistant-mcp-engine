<?php

namespace Magicoli\AssistantMcpEngine\Ai\Tasks;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Model;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Magicoli\AssistantMcpEngine\Jobs\RunAssistantTask;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;
use Magicoli\AssistantMcpEngine\Models\AssistantTask;
use Stringable;

/**
 * Hands a long job (a build, a correction to one, a long search) to a background task of the same
 * assistant: it runs on the queue, talks to the person who asked by itself, and reports back to this
 * conversation. One open task per assistant at a time.
 */
class StartTask implements Tool
{
    /**
     * @param  array{name?: string, id?: ?string, channel?: string, key?: ?string}  $requester
     */
    public function __construct(
        protected Assistant $assistant,
        protected ?AssistantAvatar $avatar,
        protected array $requester,
        protected ?Model $holder,
    ) {}

    public function name(): string
    {
        return 'start_task';
    }

    public function description(): Stringable|string
    {
        $kinds = collect($this->assistant->experts())
            ->map(fn (array $expert, string $key): string => "- {$key} ({$expert['name']}): {$expert['description']}")
            ->implode("\n");

        return config('prompts.task_tools.start_task').($kinds !== '' ? "\n".config('prompts.task_tools.kinds')."\n".$kinds : '');
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'brief' => $schema->string()
                ->description('The whole task, self-contained: the task does not see this conversation. Who asked, '
                    .'their request in their own words, where, what stands around, size and style wishes; for a '
                    .'correction, what exists and exactly what to change.')
                ->required(),
            ...($this->assistant->experts() !== [] ? ['kind' => $schema->string()
                ->enum(array_keys($this->assistant->experts()))
                ->description('The kind of work, from the list in this tool\'s description.')] : []),
        ];
    }

    public function handle(Request $request): Stringable|string
    {
        $open = $this->assistant->tasks()->open()->latest('id')->first();

        if ($open) {
            return "Not started: task #{$open->id} is still {$open->status} (« ".str($open->brief)->limit(120)." »). "
                .'Wait for its report, or cancel it with cancel_task first.';
        }

        $task = $this->assistant->tasks()->create([
            'assistant_avatar_id' => $this->avatar?->getKey(),
            'requester' => $this->requester,
            'holder_type' => $this->holder?->getMorphClass(),
            'holder_id' => $this->holder?->getKey(),
            'brief' => trim($request->string('brief')),
            'kind' => array_key_exists((string) $request->string('kind'), $this->assistant->experts()) ? (string) $request->string('kind') : null,
            'status' => AssistantTask::QUEUED,
        ]);

        RunAssistantTask::dispatch($task);

        return "Task #{$task->id} started in the background. It talks to ".($this->requester['name'] ?? 'the person')
            .' by itself while it works, and its result comes back to them by itself when it ends. Tell them in one '
            .'sentence what you launched and that the result will follow; do not do the task yourself.';
    }
}
