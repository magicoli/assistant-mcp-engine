<?php

use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\PendingStep;
use Laravel\Ai\Responses\Data\FinishReason;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\Step;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Responses\Data\ToolResult;
use Magicoli\AssistantMcpEngine\Ai\Agents\PersonalAssistant;
use Magicoli\AssistantMcpEngine\Ai\Middleware\StopRepeats;

/** A step that made one tool call. */
function calledStep(string $tool, array $arguments, string $result): Step
{
    return new Step('', [new ToolCall('id', $tool, $arguments)], [new ToolResult('id', $tool, $arguments, $result)],
        FinishReason::ToolCalls, new TextUsage, new Meta, '', []);
}

/** What the model gets before the step that follows these: its notes and its tool choice. */
function afterSteps(array $steps): array
{
    $sent = null;
    (new StopRepeats)->handle(new PendingStep(count($steps), false, 'hetzner', 'glm', null, [], [], null, null, $steps),
        function (PendingStep $step) use (&$sent): void {
            $sent = $step;
        });

    return [
        'note' => collect($sent->messages)->map(fn (UserMessage $message): string => $message->content)->implode(''),
        'tools' => $sent->options?->toolChoice?->mode,
    ];
}

describe('the same tool call again and again', function () {
    $look = fn (string $result = 'ball'): Step => calledStep('prim_list_nearby', ['nameContains' => 'ball'], $result);

    test('the third same answer brings a note, the sixth closes the tools', function () use ($look) {
        expect(afterSteps([$look(), $look()]))->toBe(['note' => '', 'tools' => null])
            ->and(afterSteps([$look(), $look(), $look()]))->note->toContain('prim_list_nearby', 'next thing')->tools->toBeNull()
            ->and(afterSteps(array_fill(0, 6, $look())))->note->toContain('not done')->tools->toBe('none');
    });

    test('answers that only alternate do not hide the loop', function () use ($look) {
        expect(afterSteps([$look('a'), $look('b'), $look('a'), $look('b'), $look('a'), $look('b'), $look('a')]))->tools->toBe('none');
    });

    test('new answers, another call in between and waiting are left alone', function () use ($look) {
        $nothing = ['note' => '', 'tools' => null];

        expect(afterSteps(array_map(fn (int $page): Step => $look("page {$page}"), range(1, 20))))->toBe($nothing)
            ->and(afterSteps([...array_fill(0, 8, $look()), calledStep('prim_touch', ['localId' => 1], 'ok')]))->toBe($nothing)
            ->and(afterSteps(array_fill(0, 20, calledStep('wait', ['seconds' => 60], 'Waited 60 s.'))))->toBe($nothing)
            ->and(afterSteps([]))->toBe($nothing);
    });

    test('every assistant has it', function () {
        expect(collect((new PersonalAssistant)->middleware())->contains(fn (object $middleware): bool => $middleware instanceof StopRepeats))->toBeTrue();
    });
});

test('touching an object and answering its menu never wait behind the tool search', function () {
    expect(config('assistant-mcp-engine.tool_search.loaded'))
        ->toContain('prim_touch', 'prim_touch_by_name', 'list_script_dialogs', 'script_dialog_choice');
});
