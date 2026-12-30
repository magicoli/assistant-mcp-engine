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
 * takes: the latest ones only (see BATCH). The stored conversation is left as it is.
 */
class ShowToolImages
{
    /**
     * Only the latest tool images go in full, between BATCH and twice that many: the older ones keep their
     * ⟦image …⟧ mark (show_image shows one again). The cut moves BATCH images at a time, so the start of
     * the conversation, which the provider caches, changes rarely.
     */
    public const BATCH = 4;

    public function handle(PendingStep $step, Closure $next): mixed
    {
        $images = app(AssistantImages::class);
        $shown = [];

        foreach ($step->messages as $index => $message) {
            if ($message instanceof ToolResultMessage) {
                $named = $message->toolResults
                    ->flatMap(fn (ToolResult $result): array => is_string($result->result) ? $images->namedIn($result->result) : [])
                    ->all();

                if ($named !== []) {
                    $shown[$index] = $named;
                }
            }
        }

        $count = count($shown);
        $shown = array_slice($shown, max(0, $count - ($count % self::BATCH) - self::BATCH), preserve_keys: true);
        $messages = [];

        foreach ($step->messages as $index => $message) {
            $messages[] = $message;

            if (isset($shown[$index])) {
                $messages[] = new UserMessage((string) config('prompts.tool_images'), $shown[$index]);
            }
        }

        return $next($step->withMessages($messages));
    }
}
