<?php

namespace Magicoli\AssistantMcpEngine\Support;

use Magicoli\AssistantMcpEngine\Ai\Tools\WebFetch;

/**
 * The web pages a turn may open: only on the domains of links the person gave and on the assistant's
 * always-allowed ones, a few per turn. The engine opens them itself, whatever model answers and with or
 * without an avatar, so one rule holds everywhere.
 */
final class WebFetchAccess
{
    public const MAX_FETCHES_PER_TURN = 3;

    /** A background task works longer than a turn. */
    public const MAX_FETCHES_PER_TASK = 20;

    /**
     * Lowercase host names of the http(s) links in these texts, IP addresses left out. A leading
     * "www." is dropped: the providers' lists include subdomains, so the site answers both ways.
     *
     * @param  iterable<?string>  $texts
     * @return list<string>
     */
    public static function domains(iterable $texts): array
    {
        $texts = collect($texts)->filter(fn (?string $text): bool => filled($text))->implode("\n");

        preg_match_all('~\bhttps?://[^\s<>"\'`()\[\]{}]+~i', $texts, $matches);

        return collect($matches[0])
            ->map(fn (string $url): ?string => parse_url($url, PHP_URL_HOST) ?: null)
            ->filter(fn (?string $host): bool => $host !== null && str_contains($host, '.') && filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) === false)
            ->map(fn (string $host): string => preg_replace('/^www\.(?=[^.]+\.)/', '', rtrim(strtolower($host), '.')))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * The web fetch tool for these domains, null when there is none to allow.
     *
     * @param  list<string>  $domains
     */
    public static function tool(array $domains, int $max = self::MAX_FETCHES_PER_TURN): ?WebFetch
    {
        return $domains === [] ? null : new WebFetch($domains, $max);
    }
}
