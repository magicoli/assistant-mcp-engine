<?php

namespace Magicoli\AssistantMcpEngine\Ai\Middleware;

use Closure;
use Illuminate\Support\Arr;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\PendingStep;
use Laravel\Ai\Responses\Data\Step;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Responses\Data\ToolResult;
use Laravel\Ai\ToolChoice;
use Magicoli\AssistantMcpEngine\Ai\Tasks\Wait;

/**
 * A model may repeat the same tool call without end, whatever it answers. Once the last calls brought nothing
 * new 'repeats.notice' times, a note tells it to move on; after 'repeats.stop' times, it must answer without
 * tools. A repeated call whose result changes (a list read page by page, a wait) is left alone.
 */
class StopRepeats
{
    public function handle(PendingStep $step, Closure $next): mixed
    {
        $repeats = self::repeats($step->steps);
        $notice = (int) config('assistant-mcp-engine.repeats.notice', 2);
        $stop = (int) config('assistant-mcp-engine.repeats.stop', 5);

        if ($stop > 0 && $repeats >= $stop) {
            return $next($this->note($step, 'prompts.repeats.stop')->withToolChoice(ToolChoice::none));
        }

        return $next($notice > 0 && $repeats >= $notice ? $this->note($step, 'prompts.repeats.notice') : $step);
    }

    /**
     * How many of the latest steps, all making the same calls, brought a result already seen among them.
     *
     * @param  list<Step>  $steps
     */
    public static function repeats(array $steps): int
    {
        $last = Arr::last($steps);

        if (! $last || $last->toolCalls === [] || collect($last->toolCalls)->contains(fn (ToolCall $call): bool => $call->name === (new Wait)->name())) {
            return 0;
        }

        $calls = self::calls($last);
        $count = 0;
        $results = [];

        foreach (array_reverse($steps) as $step) {
            if (self::calls($step) !== $calls) {
                break;
            }

            $count++;
            $results[md5((string) json_encode(array_map(fn (ToolResult $result): mixed => $result->result, $step->toolResults)))] = true;
        }

        return $count - count($results);
    }

    private static function calls(Step $step): string
    {
        return (string) json_encode(array_map(fn (ToolCall $call): array => [$call->name, $call->arguments], $step->toolCalls));
    }

    /** A note after the last results, for this step only: the stored conversation is left as it is. */
    private function note(PendingStep $step, string $prompt): PendingStep
    {
        $tool = Arr::last($step->steps)->toolCalls[0]->name;

        return $step->withMessages([...$step->messages, new UserMessage(strtr((string) config($prompt), [':tool' => $tool]))]);
    }
}
