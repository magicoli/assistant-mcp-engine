<?php

namespace Magicoli\AssistantMcpEngine\Support\Ai;

use Illuminate\Support\Facades\Log;
use Laravel\Ai\Events\AgentPrompted;
use Laravel\Ai\Responses\Data\ToolCall;
use Magicoli\AssistantMcpEngine\Ai\Agents\PersonalAssistant;

/**
 * Logs a turn whose reply says something was noted or will be remembered while no memory was saved
 * in that turn.
 */
class MemoryClaims
{
    /** Tools that save a memory. */
    private const SAVING_TOOLS = ['create_memory', 'update_memory'];

    /** "Noted", "I'll remember", in the languages of the assistants. */
    private const CLAIM = '/(?:\bc\'est not[ée]|\bj\'ai (?:bien )?not[ée]|\bnot[ée] (?:pour|dans|en)|\bje (?:le |m\'en )?(?:retiens|souviendrai)|\b(?:enregistr[ée]|gard[ée]) en m[ée]moire'
        .'|\bnoted\b|\bi(?:\'ll| will) remember|\bsaved (?:it )?(?:to|in) (?:my )?memory'
        .'|\bgenoteerd\b|\bik (?:zal het )?onthouden?\b)/iu';

    public function handle(AgentPrompted $event): void
    {
        if (! $event->prompt->agent instanceof PersonalAssistant || ! preg_match(self::CLAIM, (string) $event->response->text)) {
            return;
        }

        $saved = collect($event->response->toolCalls)
            ->contains(fn (ToolCall $call): bool => in_array(preg_replace('/^.*?(create_memory|update_memory)$/', '$1', $call->name), self::SAVING_TOOLS, true));

        if (! $saved) {
            Log::warning('An assistant said it noted something without saving a memory in that turn.', [
                'conversation_id' => $event->response->conversationId ?? null,
                'invocation_id' => $event->invocationId,
            ]);
        }
    }
}
