<?php

namespace Magicoli\AssistantMcpEngine\Support;

use Magicoli\AssistantMcpEngine\Support\Ai\ToolRecord;

/**
 * The web addresses an assistant's owner gave in a conversation: those written in his own messages, and
 * the one link the assistant showed him when his next message is a short yes. A connector opens them
 * like the links its handler writes in-world.
 */
final class OwnerLinks
{
    /** Words or phrases that open a yes. */
    private const YES_STARTS = [
        'oui', 'yes', 'ok', 'okay', "d'accord", 'd accord', 'dac', 'vas-y', 'vas y', 'go', 'ouais', 'yep', 'yeah', 'sure',
        'volontiers', 'bien sûr', 'bien sur', 'go ahead', "c'est bon", 'approuvé', 'approved', 'please', 'regarde', 'look',
        'lis-la', 'lis la', 'ouvre', 'open it', 'fais-le', 'fais le', 'do it', 'allez', 'carrément', 'of course', 'absolument', 'absolutely',
    ];

    private const REFUSAL = "/\b(non|no|nope|not|pas|don't|dont|never|jamais|attends|wait|later|plus tard|surtout pas|stop)\b/u";

    private const MAX_YES_WORDS = 8;

    /**
     * The links of the owner's messages, then the one link of the assistant's last message when his
     * answer is a short yes.
     *
     * @param  iterable<?string>  $ownTexts  his messages, the answer last
     * @return list<string>
     */
    public static function from(iterable $ownTexts, ?string $lastAssistantText, string $answer): array
    {
        // The record of the tools it used is no word of the assistant: a link in it was never shown.
        $shown = self::urls([ToolRecord::strip((string) $lastAssistantText)]);
        $approved = count($shown) === 1 && self::isYes($answer) ? $shown : [];

        return array_values(array_unique([...self::urls($ownTexts), ...$approved]));
    }

    /**
     * The http(s) addresses in these texts, in order, once each, without the punctuation that ends a sentence.
     *
     * @param  iterable<?string>  $texts
     * @return list<string>
     */
    public static function urls(iterable $texts): array
    {
        preg_match_all('~https?://[^\s<>"\'`{}|\\\\^]+~i', collect($texts)->filter()->implode("\n"), $matches);

        return collect($matches[0])
            ->map(fn (string $url): string => rtrim($url, '.,;:!?)]»”’\'"'))
            ->filter(fn (string $url): bool => filled(parse_url($url, PHP_URL_HOST)) && parse_url($url, PHP_URL_USER) === null)
            ->unique()
            ->values()
            ->all();
    }

    /** Whether a message is a short yes: it opens with a yes, holds no refusal word and stays short. */
    public static function isYes(string $text): bool
    {
        // A channel tag such as "[talk]" is not part of the answer.
        $answer = preg_replace('/^\s*\[[a-z]+\]\s*/i', '', mb_strtolower($text));
        $answer = trim(preg_replace('/\s+/u', ' ', preg_replace("/[^\p{L}\p{N}' -]/u", ' ', $answer)));

        if ($answer === '' || preg_match(self::REFUSAL, $answer) || count(explode(' ', $answer)) > self::MAX_YES_WORDS) {
            return false;
        }

        return collect(self::YES_STARTS)->contains(fn (string $start): bool => $answer === $start || str_starts_with($answer, $start.' '));
    }
}
