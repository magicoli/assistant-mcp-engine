<?php

namespace Magicoli\AssistantMcpEngine\Support;

use Laravel\Ai\Ai;
use Laravel\Ai\Contracts\Providers\SupportsWebFetch;
use Laravel\Ai\Providers\Tools\WebFetch;

/**
 * The provider-side web fetch a chat turn may use: only the domains of links the person
 * wrote themselves, never on a provider that ignores that list, a few fetches per turn.
 * The fetch runs at the provider, never from this server.
 */
final class WebFetchAccess
{
    /** Providers whose web fetch honours allowed_domains; Gemini's URL context takes no list. */
    public const PROVIDERS = ['anthropic', 'openrouter'];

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
     * The web fetch tool for these domains, or null when there is none to allow, when no provider
     * of the turn enforces the list, or when one would fetch without enforcing it. A provider that
     * has no web fetch at all changes nothing for the others: laravel/ai drops the tool for it.
     *
     * @param  list<string>  $domains
     * @param  list<string>  $providers
     */
    public static function tool(array $domains, array $providers): ?WebFetch
    {
        if ($domains === [] || array_intersect($providers, self::PROVIDERS) === []) {
            return null;
        }

        if (collect($providers)->diff(self::PROVIDERS)->contains(fn (string $provider): bool => self::fetches($provider))) {
            return null;
        }

        return new WebFetch(self::MAX_FETCHES_PER_TURN, $domains);
    }

    /** This provider has a web fetch of its own; one that cannot be read is taken as having it. */
    private static function fetches(string $provider): bool
    {
        return rescue(fn (): bool => Ai::textProvider($provider) instanceof SupportsWebFetch, true, report: false);
    }
}
