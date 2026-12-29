<?php

namespace Magicoli\AssistantMcpEngine\Ai\InWorld;

use Illuminate\Support\Str;

/**
 * The connector tools that send text in-world, to tell a reply one of the turn's tool calls already said.
 */
final class FirstLine
{
    /** Connector tools that send text in-world: a line they already sent is not sent again. */
    public const SENDING_TOOLS = ['chat', 'chat_whisper', 'chat_shout', 'send_instant_message', 'group_chat_send'];

    /**
     * Whether one of these tool calls sends these words in-world.
     *
     * @param  iterable<int, object>  $toolCalls
     */
    public static function saidBy(iterable $toolCalls, string $text): bool
    {
        $text = self::normalize($text);

        return collect($toolCalls)->contains(function (object $call) use ($text): bool {
            $name = preg_replace('/^avatar\d+_/', '', (string) $call->name);

            return in_array($name, self::SENDING_TOOLS, true)
                && collect($call->arguments)->contains(fn (mixed $value): bool => is_string($value) && self::normalize($value) === $text);
        });
    }

    private static function normalize(string $text): string
    {
        return Str::lower(trim(preg_replace('/\s+/u', ' ', str_replace(['%not_for_me%', '%quit%'], '', $text))));
    }
}
