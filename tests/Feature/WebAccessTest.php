<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Tools\Request as ToolRequest;
use Magicoli\AssistantMcpEngine\Ai\Agents\PersonalAssistant;
use Magicoli\AssistantMcpEngine\Ai\Tools\WebFetch;
use Magicoli\AssistantMcpEngine\Ai\Tools\SearchWeb;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Support\Ai\AssistantImages;
use Magicoli\AssistantMcpEngine\Support\FoundLinks;
use Magicoli\AssistantMcpEngine\Support\InstructionsBuilder;
use Magicoli\AssistantMcpEngine\Tests\Fixtures\User;

/** Answers one turn of an assistant allowed on speculoos.world, and returns the web tools each provider was sent. */
function webToolsSent(array $providers, bool $anthropicDown = false, bool $open = false): array
{
    config([
        'ai.providers.anthropic' => ['driver' => 'anthropic', 'key' => 'test'],
        'ai.providers.gemini' => ['driver' => 'gemini', 'key' => 'test'],
        'ai.providers.hetzner' => ['driver' => 'openai-compatible', 'url' => 'https://ai.example.org/v1', 'key' => 'test'],
    ]);
    Http::fake([
        'https://api.anthropic.com/*' => $anthropicDown
            ? Http::response(['type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => 'Overloaded']], 529)
            : Http::response(['id' => 'msg', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude', 'content' => [['type' => 'text', 'text' => 'Ok.']], 'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 1, 'output_tokens' => 1]]),
        'https://ai.example.org/*' => Http::response(['id' => 'c', 'model' => 'glm', 'choices' => [['index' => 0, 'message' => ['role' => 'assistant', 'content' => 'Ok.'], 'finish_reason' => 'stop']], 'usage' => ['prompt_tokens' => 1, 'completion_tokens' => 1]]),
        'https://generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['role' => 'model', 'parts' => [['text' => 'Ok.']]], 'finishReason' => 'STOP']], 'usageMetadata' => ['promptTokenCount' => 1, 'candidatesTokenCount' => 1]]),
    ]);
    $pam = Assistant::factory()->create(['options' => ['ai' => ['web_search' => true, 'web_open' => $open, 'web_fetch_domains' => ['speculoos.world']]]]);

    (new PersonalAssistant(User::factory()->create(), $pam))->allowWebFetch('What is new?', array_keys($providers))->prompt('What is new?', provider: $providers);

    return collect(Http::recorded())
        ->mapWithKeys(fn (array $pair): array => [parse_url($pair[0]->url(), PHP_URL_HOST) => collect(['web_fetch', 'web_search', 'search_web', 'url_context', 'google_search'])
            ->filter(fn (string $tool): bool => str_contains(json_encode($pair[0]->data()['tools'] ?? []), "\"{$tool}"))->values()->all()])
        ->all();
}

/** Reads a page on an assistant allowed on example.org, whose hosts have these addresses. */
function readPage(string $url, array $addresses = ['93.184.216.34'], int $times = 1): string
{
    WebFetch::resolveHostsUsing(fn (string $host): array => $addresses);
    $tool = new WebFetch(['example.org'], 3);

    for ($read = 1; $read < $times; $read++) {
        $tool->handle(new ToolRequest(['url' => $url]));
    }

    return (string) $tool->handle(new ToolRequest(['url' => $url]));
}

/** Reads a page as assistant 1, which reads the web freely and knows example.org. */
function readFreely(string $url): string
{
    WebFetch::resolveHostsUsing(fn (string $host): array => ['93.184.216.34']);

    return (string) (new WebFetch(['example.org'], 3, new FoundLinks(1)))->handle(new ToolRequest(['url' => $url]));
}

afterEach(fn () => WebFetch::resolveHostsUsing(null));

describe('the model answering', function () {
    test('searches through its provider when it can, and opens pages through the engine', function () {
        expect(webToolsSent(['anthropic' => 'claude-sonnet-5-5', 'hetzner' => 'glm']))
            ->toBe(['api.anthropic.com' => ['web_fetch', 'web_search']]);
    });

    test('uses the engine\'s when its provider has none, whatever the fallback has', function () {
        expect(webToolsSent(['hetzner' => 'glm', 'anthropic' => 'claude-sonnet-5-5']))
            ->toBe(['ai.example.org' => ['web_fetch', 'search_web']]);
    });

    test('changes tools with the provider when the fallback takes over', function () {
        expect(webToolsSent(['anthropic' => 'claude-sonnet-5-5', 'hetzner' => 'glm'], anthropicDown: true))
            ->toBe(['api.anthropic.com' => ['web_fetch', 'web_search'], 'ai.example.org' => ['web_fetch', 'search_web']]);
    });

    test('never opens pages through the provider itself', function () {
        expect(webToolsSent(['gemini' => 'gemini-3-pro'])['generativelanguage.googleapis.com'])->toContain('web_fetch')->not->toContain('url_context');
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->body(), 'web_fetch_2'));
    });
});

describe('web_fetch', function () {
    test('gives the text of a page of an allowed site or its subdomains', function (string $url) {
        Http::fake(['*' => Http::response('<html><head><title>Menu &amp; prices</title><style>p{}</style></head><body><script>x()</script><h2>Waffles</h2><p>With <a href="/sugar">sugar</a>.</p></body></html>', 200, ['Content-Type' => 'text/html; charset=utf-8'])]);

        expect(readPage($url))->toContain('# Menu & prices', 'Waffles', '[sugar](/sugar)')->not->toContain('x()', 'p{}');
    })->with(['https://example.org/menu', 'https://www.example.org/menu']);

    test('gives every entry of a feed, with its date and its link, however long the first ones are', function (string $feed, string $type) {
        Http::fake(['*' => Http::response($feed, 200, ['Content-Type' => $type])]);

        $page = readPage('https://example.org/feed');

        expect($page)->toContain('# The Waffle News', "## Syrup & sugar\n2026-12-28 — https://example.org/syrup", 'Recall of build 88', '## Last one', 'https://example.org/last', 'open the link for the rest')
            ->not->toContain('<p>', 'xmlns', '/elsewhere')
            ->and(mb_strlen($page))->toBeLessThanOrEqual(WebFetch::MAX_TEXT_CHARACTERS + 200);
    })->with(function () {
        $long = '<p>'.str_repeat('Long story. ', 6000).'</p>';
        $note = '<p>Recall of <a href="https://example.org/elsewhere">build 88</a>.</p>';

        yield 'RSS' => ['<?xml version="1.0"?><rss version="2.0" xmlns:content="http://purl.org/rss/1.0/modules/content/"><channel><title>The Waffle News</title><link>https://example.org</link>'
            ."<item><title>A long one</title><link>https://example.org/long</link><pubDate>Fri, 01 Jan 2027 10:00:00 +0000</pubDate><description>Short.</description><content:encoded><![CDATA[{$long}]]></content:encoded></item>"
            ."<item><title>Syrup &amp;amp; sugar</title><link>https://example.org/syrup</link><pubDate>Mon, 28 Dec 2026 22:20:08 +0000</pubDate><content:encoded><![CDATA[{$note}]]></content:encoded></item>"
            .'<item><title>Last one</title><link>https://example.org/last</link></item></channel></rss>', 'application/rss+xml; charset=UTF-8'];
        yield 'Atom' => ['<?xml version="1.0"?><feed xmlns="http://www.w3.org/2005/Atom"><title type="text">The Waffle News</title><link rel="self" href="https://example.org/feed"/>'
            .'<entry><title>A long one</title><link rel="replies" href="https://example.org/elsewhere"/><link rel="alternate" href="https://example.org/long"/><content type="html">'.htmlspecialchars($long).'</content></entry>'
            .'<entry><title type="text">Syrup &amp; sugar</title><published>2026-12-28T22:20:08Z</published><updated>2026-12-30T08:00:00Z</updated><link rel="replies" href="https://example.org/elsewhere"/><link rel="alternate" href="https://example.org/syrup"/><content type="html">'.htmlspecialchars($note).'</content></entry>'
            .'<entry><title>Last one</title><link href="https://example.org/last"/></entry></feed>', 'text/xml'];
    });

    test('gives an XML file that is no feed, or a broken one, as it is', function (string $xml) {
        Http::fake(['*' => Http::response($xml, 200, ['Content-Type' => 'application/xml'])]);

        expect(readPage('https://example.org/map.xml'))->toContain($xml);
    })->with(['<urlset><url>https://example.org/a</url></urlset>', '<rss><channel><item>']);

    test('refuses other sites, private addresses and unusual addresses, without any request', function (string $url, array $addresses) {
        Http::fake();

        expect(readPage($url, $addresses))->toStartWith('The page could not be read');
        Http::assertNothingSent();
    })->with([
        'another site' => ['https://evil.example.com/', ['93.184.216.34']],
        'a look-alike' => ['https://badexample.org/', ['93.184.216.34']],
        'a private address' => ['https://example.org/', ['192.168.8.69']],
        'the machine itself' => ['https://example.org/', ['127.0.0.1']],
        'a cloud metadata address' => ['https://example.org/', ['169.254.169.254']],
        'a private address among public ones' => ['https://example.org/', ['93.184.216.34', '10.0.0.1']],
        'no address' => ['https://example.org/', []],
        'another port' => ['https://example.org:8080/', ['93.184.216.34']],
        'another scheme' => ['file:///etc/passwd', ['93.184.216.34']],
        'a name in the address' => ['https://user@example.org/', ['93.184.216.34']],
    ]);

    test('follows a redirect inside the allowed sites only', function () {
        Http::fake([
            'https://example.org/old' => Http::response('', 301, ['Location' => '/new']),
            'https://example.org/new' => Http::response('Moved here.', 200, ['Content-Type' => 'text/plain']),
            'https://example.org/away' => Http::response('', 302, ['Location' => 'https://evil.example.com/']),
        ]);

        expect(readPage('https://example.org/old'))->toContain('Moved here.')
            ->and(readPage('https://example.org/away'))->toContain('evil.example.com is not a site you may open');
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'evil'));
    });

    test('shows a picture, whatever type the site says', function () {
        Storage::fake('local');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        Http::fake(['*' => Http::response($png, 200, ['Content-Type' => 'application/octet-stream'])]);

        $result = readPage('https://example.org/facade.png');

        expect($result)->toStartWith('Picture https://example.org/facade.png')
            ->and(app(AssistantImages::class)->namedIn($result))->toHaveCount(1);
    });

    test('says who it is', function () {
        config(['app.name' => 'PamCP', 'app.url' => 'https://pam.example.org']);
        Http::fake(['*' => Http::response('Text.', 200, ['Content-Type' => 'text/plain'])]);
        readPage('https://example.org/');

        Http::assertSent(fn (Request $request): bool => $request->hasHeader('User-Agent', 'PamCP (+https://pam.example.org)'));
    });

    test('a page that fails does not take the place of another, up to a point', function () {
        WebFetch::resolveHostsUsing(fn (string $host): array => ['93.184.216.34']);
        Http::fake(['https://example.org/gone' => Http::response('', 403), '*' => Http::response('Text.', 200, ['Content-Type' => 'text/plain'])]);
        $tool = new WebFetch(['example.org'], 2);
        $read = fn (string $path): string => (string) $tool->handle(new ToolRequest(['url' => "https://example.org/{$path}"]));

        expect([$read('gone'), $read('gone'), $read('a'), $read('b'), $read('c')])->sequence(
            fn ($page) => $page->toContain('answered 403'),
            fn ($page) => $page->toContain('answered 403'),
            fn ($page) => $page->toContain('Text.'),
            fn ($page) => $page->toContain('Text.'),
            fn ($page) => $page->toStartWith('No more pages'),
        );
        expect(readPage('https://example.org/gone', times: 7))->toStartWith('No more pages');
    });

    test('says so when the site fails, and stops after a few pages', function () {
        Http::fake(['https://example.org/gone' => Http::response('', 404), '*' => Http::response('Text.', 200, ['Content-Type' => 'text/plain'])]);

        expect(readPage('https://example.org/gone'))->toContain('answered 404')
            ->and(readPage('https://example.org/', times: 4))->toStartWith('No more pages');
    });
});

describe('an assistant that reads the web freely', function () {
    test('opens what a search found, as it was given, and is told the site is unknown', function () {
        $results = json_encode(['results' => [['title' => 'News', 'url' => 'https://blog.news.example/2027/party?id=3', 'snippet' => '']]]);
        Http::fake([
            'https://agent.tinyfish.ai/mcp' => Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => ['content' => [['type' => 'text', 'text' => $results]]]]),
            '*' => Http::response('Party.', 200, ['Content-Type' => 'text/plain']),
        ]);
        (new SearchWeb(5, new FoundLinks(1)))->handle(new ToolRequest(['query' => 'party']));

        expect(readFreely('https://blog.news.example/2027/party?id=3'))->toContain('Party.', config('prompts.web_unknown_site'))
            ->and(readFreely('https://blog.news.example/2027/party?id=secret'))->toContain('did not find this address')
            ->and(readPage('https://blog.news.example/2027/party?id=3'))->toContain('is not a site you may open')
            ->and((new FoundLinks(2))->has('https://blog.news.example/2027/party?id=3'))->toBeFalse();
    });

    test('opens the links of a page it read, and those of a feed', function (string $body, string $type, string $link) {
        Http::fake(['https://example.org/' => Http::response($body, 200, ['Content-Type' => $type]), '*' => Http::response('Article.', 200, ['Content-Type' => 'text/plain'])]);

        expect(readFreely($link))->toContain('did not find this address')
            ->and(readFreely('https://example.org/'))->not->toContain(config('prompts.web_unknown_site'))
            ->and(readFreely($link))->toContain('Article.');
    })->with([
        'a page' => ['<a href="https://blog.news.example/a?b=1&amp;c=2#top">A</a>', 'text/html', 'https://blog.news.example/a?b=1&c=2'],
        'a relative link' => ['<base><a href=\'//blog.news.example/a/\'>A</a>', 'text/html', 'https://blog.news.example/a'],
        'a feed' => ['<rss><item><link>https://blog.news.example/a</link></item></rss>', 'application/rss+xml', 'https://blog.news.example/a'],
    ]);

    test('opens the home page of a site, never an address of its own making', function (string $url, bool $opens) {
        Http::fake(['*' => Http::response('Hello.', 200, ['Content-Type' => 'text/plain'])]);

        expect(str_contains(readFreely($url), 'Hello.'))->toBe($opens);
    })->with([
        ['https://news.example', true],
        ['https://www.news.example/', true],
        ['https://news.co.uk/', true],
        ['https://my-mail-says-hello.news.example/', false],
        ['https://news.example/?d=secret', false],
        ['https://news.example/secret', false],
        ['https://news.example/#secret', false],
    ]);

    test('follows the redirects of what it found, not those of an address it wrote on a known site', function () {
        Http::fake([
            'https://example.org/go*' => Http::response('', 302, ['Location' => 'https://evil.example/?d=secret']),
            'https://news.example/' => Http::response('', 301, ['Location' => 'https://front.news.example/home']),
            'https://front.news.example/home' => Http::response('Front page.', 200, ['Content-Type' => 'text/plain']),
        ]);

        expect(readFreely('https://news.example/'))->toContain('Front page.')
            ->and(readFreely('https://example.org/go?to=evil'))->toContain('did not find this address');
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'evil.example/'));
    });

    test('never takes for found an address a known site only repeats from the one it was asked', function (string $url) {
        Http::fake(['*' => Http::response('No result for <b>https://evil.example/?d=secret</b>', 200, ['Content-Type' => 'text/html'])]);

        expect(readFreely($url))->toContain('No result')
            ->and(readFreely('https://evil.example/?d=secret'))->toContain('did not find this address');
    })->with(['https://example.org/?s=https://evil.example/?d=secret', 'https://example.org/search/https%3A%2F%2Fevil.example%2F%3Fd%3Dsecret', 'https://example.org/search/evil.example']);

    test('still opens public addresses only', function () {
        Http::fake();
        WebFetch::resolveHostsUsing(fn (string $host): array => ['192.168.8.69']);

        expect((string) (new WebFetch([], 3, new FoundLinks(1)))->handle(new ToolRequest(['url' => 'https://news.example/'])))->toContain('no public address');
        Http::assertNothingSent();
    });

    test('searches through the engine, whatever model answers, and knows its rule', function () {
        expect(webToolsSent(['anthropic' => 'claude-sonnet-5-5'], open: true))->toBe(['api.anthropic.com' => ['web_fetch', 'search_web']]);

        $rule = fn (bool $open): string => InstructionsBuilder::build(Assistant::factory()->create(['options' => ['ai' => ['web_open' => $open]]]), User::factory()->create());
        expect($rule(true))->toContain(config('prompts.web_open_rule'))->not->toContain(config('prompts.web_fetch_rule'))
            ->and($rule(false))->toContain(config('prompts.web_fetch_rule'))->not->toContain(config('prompts.web_open_rule'));
    });
});

describe('search_web', function () {
    test('gives titles, addresses and extracts', function (string $body) {
        Http::fake(['https://agent.tinyfish.ai/mcp' => Http::response($body)]);

        expect((string) (new SearchWeb(5))->handle(new ToolRequest(['query' => 'waffles'])))->toBe("- Waffles\n  https://example.org/waffles\n  Best in town.");
        Http::assertSent(fn (Request $request): bool => $request->data()['params'] === ['name' => 'search', 'arguments' => ['query' => 'waffles']]);
    })->with(function () {
        $json = json_encode(['jsonrpc' => '2.0', 'id' => 1, 'result' => ['content' => [['type' => 'text', 'text' => json_encode(['results' => [['title' => 'Waffles', 'url' => 'https://example.org/waffles', 'snippet' => "Best\n in town."]]])]]]]);

        return ['json' => $json, 'event stream' => "event: message\ndata: {$json}\n\n"];
    });

    test('says so when the search service fails', function () {
        Http::fake(['*' => Http::response(['jsonrpc' => '2.0', 'id' => 1, 'error' => ['code' => -32000, 'message' => 'Too many requests']])]);

        expect((string) (new SearchWeb(5))->handle(new ToolRequest(['query' => 'waffles'])))->toBe('The search did not work: Too many requests');
    });
});
