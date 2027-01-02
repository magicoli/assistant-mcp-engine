<?php

namespace Magicoli\AssistantMcpEngine\Support\Ai;

use Laravel\Ai\Responses\Data\FinishReason;
use Laravel\Ai\Responses\TextResponse;

/**
 * An answer that came back with nothing in it although the model did not choose to say nothing: it was cut at
 * its output limit (a model that thinks may spend it all before its first word), or it ended without a word nor
 * an act. Such an answer is never a silence: it is asked again once, then the person hears that it was cut.
 */
final class EmptyAnswer
{
    /** The model stopped at its output limit on its last step. */
    public static function cut(TextResponse $response): bool
    {
        return $response->steps->last()?->finishReason === FinishReason::Length;
    }

    /** The answer text is empty, and the model neither chose a silence marker nor acted (tools) instead. */
    public static function missing(TextResponse $response, string $answer): bool
    {
        return trim($answer) === '' && (self::cut($response) || $response->toolCalls->isEmpty());
    }
}
