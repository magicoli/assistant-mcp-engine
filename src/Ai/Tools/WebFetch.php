<?php

namespace Magicoli\AssistantMcpEngine\Ai\Tools;

use Closure;
use finfo;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use League\HTMLToMarkdown\HtmlConverter;
use Magicoli\AssistantMcpEngine\Mcp\Concerns\ReadsFileContents;
use Magicoli\AssistantMcpEngine\Support\Ai\AssistantImages;
use Magicoli\AssistantMcpEngine\Support\FoundLinks;
use Magicoli\AssistantMcpEngine\Support\WebFeed;
use RuntimeException;
use Stringable;
use Throwable;

/**
 * Opens a web page or a picture, whatever model answers: only on the domains the turn allows (see
 * WebFetchAccess), their subdomains included, and only at public addresses. Each redirect is checked like
 * the first address, and the connection goes to the very addresses that were checked. With found links, it
 * also opens those and home pages on any site, and says when the site is not a known one.
 */
class WebFetch implements Tool
{
    use ReadsFileContents;

    private const MAX_REDIRECTS = 5;

    /** @var (Closure(string): list<string>)|null */
    private static ?Closure $resolver = null;

    /** Pages read, then addresses asked for, failures included. */
    private int $reads = 0;

    private int $tries = 0;

    /** @param  list<string>  $domains */
    public function __construct(public readonly array $domains, private readonly int $max, public readonly ?FoundLinks $found = null) {}

    /** Finds a host's addresses another way than the system's DNS (tests). */
    public static function resolveHostsUsing(?Closure $resolver): void
    {
        self::$resolver = $resolver;
    }

    public function name(): string
    {
        return 'web_fetch';
    }

    public function description(): Stringable|string
    {
        return (string) config($this->found ? 'prompts.web_fetch_open' : 'prompts.web_fetch');
    }

    public function schema(JsonSchema $schema): array
    {
        return ['url' => $schema->string()->description('The full address of the page or picture, starting with https://.')->required()];
    }

    public function handle(Request $request): Stringable|string
    {
        if ($this->reads >= $this->max || ++$this->tries > 2 * $this->max) {
            return "No more pages in this answer (at most {$this->max}): answer with what you have.";
        }

        try {
            $page = $this->read(trim((string) $request->string('url')));
            $this->reads++;

            return $page;
        } catch (Throwable $exception) {
            // The HTTP client wraps the reason, a page too large for instance.
            while ($exception->getPrevious() !== null) {
                $exception = $exception->getPrevious();
            }

            return 'The page could not be read: '.Str::limit($exception->getMessage(), 300);
        }
    }

    private function read(string $url): string
    {
        // Where such an address leads is the site's choice, not the assistant's: its redirects are followed anywhere.
        $anywhere = $this->found && ($this->found->has($url) || FoundLinks::isHomePage($url));

        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $response = $this->get($url, $anywhere);

            if (! $response->redirect() || $response->header('Location') === '') {
                return $this->contents($url, $response, $anywhere);
            }

            $url = (string) UriResolver::resolve(new Uri($url), new Uri($response->header('Location')));
        }

        throw new RuntimeException('too many redirects.');
    }

    private function get(string $url, bool $anywhere): Response
    {
        [$host, $port, $addresses] = $this->allowed($url, $anywhere);

        return Http::connectTimeout(5)
            ->timeout(20)
            // Many sites refuse a client that does not say who it is.
            ->withUserAgent(Str::ascii((string) config('app.name')).' (+'.config('app.url').')')
            ->withHeaders(['Accept' => 'text/html, text/plain, application/pdf, image/*, */*;q=0.5', 'Accept-Encoding' => 'identity'])
            ->withOptions([
                'allow_redirects' => false,
                'decode_content' => false,
                'progress' => fn (int $total, int $received) => max($total, $received) > self::MAX_BYTES ? throw new RuntimeException('it is too large.') : null,
                'curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:".implode(',', $addresses)]],
            ])
            ->get($url);
    }

    /**
     * The host, port and public addresses of an address the turn may open.
     *
     * @return array{0: string, 1: int, 2: list<string>}
     */
    private function allowed(string $url, bool $anywhere): array
    {
        $parts = parse_url($url) ?: [];
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);

        if (! in_array($scheme, ['http', 'https'], true) || $host === '' || ! in_array($port, [80, 443], true) || isset($parts['user'])) {
            throw new RuntimeException('give a plain http or https address.');
        }

        if (! $anywhere && ! $this->isKnown($host)) {
            throw new RuntimeException($this->found
                ? "you did not find this address on the web. On {$host}, open a link exactly as a search or a page gave it, or the home page of the site; the person can also give you the link."
                : "{$host} is not a site you may open. The person can give you its link in this conversation.");
        }

        $addresses = self::$resolver ? (self::$resolver)($host) : (gethostbynamel($host) ?: []);

        if ($addresses === [] || collect($addresses)->contains(fn (string $address): bool => ! $this->isPublic($address))) {
            throw new RuntimeException("{$host} has no public address.");
        }

        return [$host, $port, array_values($addresses)];
    }

    /** On one of the turn's domains or their subdomains. */
    private function isKnown(string $host): bool
    {
        return collect($this->domains)->contains(fn (string $domain): bool => $host === $domain || str_ends_with($host, '.'.$domain));
    }

    private function isPublic(string $address): bool
    {
        return filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE | FILTER_FLAG_GLOBAL_RANGE) !== false;
    }

    private function contents(string $url, Response $response, bool $given): string
    {
        if ($response->failed()) {
            throw new RuntimeException("the site answered {$response->status()}.");
        }

        $body = $response->body();
        $picture = $this->picture($body);

        if ($picture !== null) {
            return "Picture {$url}{$this->notice($url)}\n\n{$picture}";
        }

        $type = strtolower(trim(Str::before($response->header('Content-Type'), ';'))) ?: (string) (new finfo(FILEINFO_MIME_TYPE))->buffer($body);

        $text = match (true) {
            in_array($type, ['text/html', 'application/xhtml+xml'], true) => $this->markdown($this->plainText($body, 'text/plain')),
            $type === 'application/pdf' => $this->pdfText($body),
            Str::endsWith($type, 'xml') => WebFeed::text($body, self::MAX_TEXT_CHARACTERS) ?? $this->plainText($body, 'text/plain'),
            str_starts_with($type, 'text/') || Str::endsWith($type, 'json') => $this->plainText($body, 'text/plain'),
            default => throw new RuntimeException("it is a {$type} file, not a page, a text, a PDF or a picture (PNG, JPEG, GIF, WebP)."),
        };

        if ($this->found && ! str_starts_with($type, 'application/pdf')) {
            $this->found->keepFromPage($url, $body, $given);
        }

        $text = trim((string) $text);

        if ($text === '') {
            throw new RuntimeException('it has no readable text.');
        }

        $cut = mb_strlen($text) > self::MAX_TEXT_CHARACTERS ? "\n\n(The page goes on: only its start is here.)" : '';

        return "Page {$url}{$this->notice($url)}\n\n".mb_substr($text, 0, self::MAX_TEXT_CHARACTERS).$cut;
    }

    /** Said before what comes from a site nobody chose. */
    private function notice(string $url): string
    {
        return $this->found && ! $this->isKnown(strtolower((string) parse_url($url, PHP_URL_HOST))) ? "\n".config('prompts.web_unknown_site') : '';
    }

    /** The marker that shows a picture to the model (see AssistantImages); null when this is none. */
    private function picture(string $body): ?string
    {
        $type = (string) (new finfo(FILEINFO_MIME_TYPE))->buffer($body);

        if (! in_array($type, self::IMAGE_TYPES, true)) {
            return null;
        }

        return app(AssistantImages::class)->keepFromTool(base64_encode($body), $type)
            ?? throw new RuntimeException('the picture is too large (at most '.$this->megabytes(AssistantImages::MAX_BYTES).' MB).');
    }

    private function markdown(string $html): string
    {
        $title = preg_match('~<title[^>]*>(.*?)</title>~is', $html, $match) ? '# '.trim(html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5))."\n\n" : '';
        $markdown = (new HtmlConverter(['strip_tags' => true, 'suppress_errors' => true, 'remove_nodes' => 'head script style noscript template svg iframe']))->convert($html);

        return $title.preg_replace("/\n\s*\n\s*\n+/", "\n\n", $markdown);
    }

    protected function contentsSource(): array
    {
        return [];
    }
}
