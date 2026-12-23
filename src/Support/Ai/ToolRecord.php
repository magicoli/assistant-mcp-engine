<?php

namespace Magicoli\AssistantMcpEngine\Support\Ai;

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
}
