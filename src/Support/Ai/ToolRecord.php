<?php

namespace Magicoli\AssistantMcpEngine\Support\Ai;

use Laravel\Ai\Responses\Data\Step;
use Laravel\Ai\Responses\TextResponse;

/**
 * The "⟦tools used: …⟧" record a past turn carries in the history the model reads (see
 * RecordingConversationStore). A model may imitate it in its own reply; nobody should ever see it.
 */
class ToolRecord
{
    /** The reply without any record, also one cut short at its end while it streams. */
    public static function strip(string $reply): string
    {
        $reply = preg_replace('/\s*⟦tools used[^⟧]*(?:⟧|$)/u', ' ', $reply) ?? $reply;

        return trim(preg_replace('/[ \t]+(\n|$)/u', '$1', $reply) ?? $reply);
    }

    /**
     * The reply of a turn without any record. When its last step holds nothing else, the text of the
     * last step that said something: the answer the model gave before a closing step of tools. That is
     * none when it is step $alreadySent, which the person already got.
     */
    /**
     * @param  int|list<int>|null  $alreadySent  steps whose text the person already got
     */
    public static function answer(TextResponse $response, int|array|null $alreadySent = null): string
    {
        $reply = self::strip((string) $response->text);

        if ($reply !== '') {
            return $reply;
        }

        $said = $response->steps->map(fn (Step $step): string => self::strip($step->text))->filter()->keys()->last();

        return $said === null || in_array($said, (array) $alreadySent, true) ? '' : self::strip($response->steps[$said]->text);
    }
}
