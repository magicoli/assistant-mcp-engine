<?php

namespace Magicoli\AssistantMcpEngine\Support;

use Laravel\Ai\Providers\Tools\WebFetch;
use Magicoli\AssistantMcpEngine\Ai\Tools\ReadWebPage;

/**
 * The web pages a turn may open: only on the domains of links the person wrote themselves and on the
 * assistant's always-allowed ones, a few per turn. The provider opens them when it honours that list,
 * the engine's own tool (ReadWebPage) otherwise.
 */
final class WebFetchAccess
{
    /** Drivers whose web fetch honours allowed_domains; Gemini's URL context takes no list. */
    private const DRIVERS = ['anthropic', 'openrouter'];

    public const MAX_FETCHES_PER_TURN = 3;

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
     * The web fetch tools for these domains: the provider's own and the engine's. The WebAccess
     * middleware keeps the one that suits the provider answering.
     *
     * @param  list<string>  $domains
     * @return list<WebFetch|ReadWebPage>
     */
    public static function tools(array $domains): array
    {
        return $domains === [] ? [] : [
            new WebFetch(self::MAX_FETCHES_PER_TURN, $domains),
            new ReadWebPage($domains, self::MAX_FETCHES_PER_TURN),
        ];
    }

    /** This provider has a web fetch of its own that honours the list of domains. */
    public static function native(string $provider): bool
    {
        return in_array(config("ai.providers.{$provider}.driver", $provider), self::DRIVERS, true);
    }
}
