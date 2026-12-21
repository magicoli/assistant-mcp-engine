<?php

namespace Magicoli\AssistantMcpEngine\Ai\Middleware;

use Closure;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\PendingStep;
use Laravel\Ai\Responses\Data\ToolResult;
use Magicoli\AssistantMcpEngine\Support\Ai\AssistantImages;

/**
 * Most providers take only text in a tool result. Before each step, the images the turn's tools
 * returned follow their tool result as a message of their own, which every provider that reads images
 * takes. The stored conversation is left as it is.
 */
class ShowToolImages
{
    public function handle(PendingStep $step, Closure $next): mixed
    {
        $images = app(AssistantImages::class);
        $messages = [];

        foreach ($step->messages as $message) {
            $messages[] = $message;

            if (! $message instanceof ToolResultMessage) {
                continue;
            }

            $shown = $message->toolResults
                ->flatMap(fn (ToolResult $result): array => is_string($result->result) ? $images->namedIn($result->result) : [])
                ->all();

            if ($shown !== []) {
                $messages[] = new UserMessage((string) config('prompts.tool_images'), $shown);
            }
        }

        return $next($step->withMessages($messages));
    }
}
