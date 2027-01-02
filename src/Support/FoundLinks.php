<?php

namespace Magicoli\AssistantMcpEngine\Support;

use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * The addresses an assistant found by itself on the web, in a search or on a page it read, kept as they
 * were given. It may open those on any site, since an address it did not write carries nothing out.
 */
final class FoundLinks
{
    private const KEPT_DAYS = 30;

    private const MAX_PER_PAGE = 1000;

    /** Second-level names shared by everyone under a country's domain (example.co.uk). */
    private const SHARED_NAMES = ['ac', 'co', 'com', 'edu', 'gob', 'gov', 'ne', 'net', 'or', 'org'];

    public function __construct(private readonly int $assistantId) {}

    /** @param  iterable<string>  $urls */
    public function keep(iterable $urls): void
    {
        $keys = collect($urls)
            ->map(fn (string $url): ?string => $this->key($url))
            ->filter()
            ->unique()
            ->take(self::MAX_PER_PAGE)
            ->mapWithKeys(fn (string $key): array => [$key => true])
            ->all();

        if ($keys !== []) {
            Cache::putMany($keys, now()->addDays(self::KEPT_DAYS));
        }
    }

    /**
     * Keeps the links of a page: HTML attributes and plain addresses (feeds, texts). A page may repeat what it
     * was asked (a search on a site), so the links of an address the assistant wrote itself are kept only
     * without a query, and never those of a host named in its path.
     */
    public function keepFromPage(string $url, string $body, bool $given): void
    {
        $base = new Uri($url);

        if (! $given && $base->getQuery() !== '') {
            return;
        }

        $asked = $given ? '' : strtolower(rawurldecode($base->getPath()));
        preg_match_all('~\bhref\s*=\s*(?:"([^"]+)"|\'([^\']+)\')~i', $body, $attributes);
        preg_match_all('~\bhttps?://[^\s<>"\'`()\[\]{}]+~i', $body, $addresses);

        $this->keep(collect([...array_filter($attributes[1]), ...array_filter($attributes[2]), ...$addresses[0]])
            ->map(fn (string $link): string => rescue(fn (): string => (string) UriResolver::resolve($base, new Uri(trim(html_entity_decode($link, ENT_QUOTES | ENT_HTML5)))), '', report: false))
            ->reject(fn (string $link): bool => str_contains($asked, strtolower(parse_url($link, PHP_URL_HOST) ?: '/'.$link))));
    }

    public function has(string $url): bool
    {
        $key = $this->key($url);

        return $key !== null && Cache::has($key);
    }

    /**
     * The home page of a site, on its own domain or "www." only: a longer host name could be made up to
     * carry something out.
     */
    public static function isHomePage(string $url): bool
    {
        $parts = parse_url($url) ?: [];
        $labels = explode('.', preg_replace('/^www\./', '', strtolower($parts['host'] ?? '')));
        $shared = count($labels) === 3 && strlen($labels[2]) === 2 && in_array($labels[1], self::SHARED_NAMES, true);

        return in_array($parts['path'] ?? '/', ['', '/'], true)
            && ! isset($parts['query']) && ! isset($parts['fragment'])
            && (count($labels) === 2 || $shared);
    }

    /** One key for the same address with or without https, "www.", a last slash or a fragment. */
    private function key(string $url): ?string
    {
        try {
            $uri = new Uri(trim($url));
        } catch (Throwable) {
            return null;
        }

        if (! in_array($uri->getScheme(), ['http', 'https'], true) || $uri->getHost() === '') {
            return null;
        }

        $address = Str::after(strtolower($uri->getHost()), 'www.').rtrim($uri->getPath(), '/').'?'.$uri->getQuery();

        return "web-found:{$this->assistantId}:".hash('sha256', $address);
    }
}
