<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Tools\Request as ToolRequest;
use Magicoli\AssistantMcpEngine\Ai\Agents\PersonalAssistant;
use Magicoli\AssistantMcpEngine\Ai\Tools\ReadWebPage;
use Magicoli\AssistantMcpEngine\Ai\Tools\SearchWeb;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Tests\Fixtures\User;

/** Answers one turn of an assistant allowed on speculoos.world, and returns the web tools each provider was sent. */
function webToolsSent(array $providers, bool $anthropicDown = false): array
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
    $pam = Assistant::factory()->create(['options' => ['ai' => ['web_search' => true, 'web_fetch_domains' => ['speculoos.world']]]]);

    (new PersonalAssistant(User::factory()->create(), $pam))->allowWebFetch('What is new?', array_keys($providers))->prompt('What is new?', provider: $providers);

    return collect(Http::recorded())
        ->mapWithKeys(fn (array $pair): array => [parse_url($pair[0]->url(), PHP_URL_HOST) => collect(['web_fetch', 'web_search', 'read_web_page', 'search_web', 'url_context', 'google_search'])
            ->filter(fn (string $tool): bool => str_contains(json_encode($pair[0]->data()['tools'] ?? []), "\"{$tool}"))->values()->all()])
        ->all();
}

/** Reads a page on an assistant allowed on example.org, whose hosts have these addresses. */
function readPage(string $url, array $addresses = ['93.184.216.34'], int $times = 1): string
{
    ReadWebPage::resolveHostsUsing(fn (string $host): array => $addresses);
    $tool = new ReadWebPage(['example.org'], 3);

    for ($read = 1; $read < $times; $read++) {
        $tool->handle(new ToolRequest(['url' => $url]));
    }

    return (string) $tool->handle(new ToolRequest(['url' => $url]));
}

afterEach(fn () => ReadWebPage::resolveHostsUsing(null));

describe('the model answering', function () {
    test('uses its provider\'s web tools when it has them', function () {
        expect(webToolsSent(['anthropic' => 'claude-sonnet-5-5', 'hetzner' => 'glm']))
            ->toBe(['api.anthropic.com' => ['web_fetch', 'web_search']]);
    });

    test('uses the engine\'s when its provider has none, whatever the fallback has', function () {
        expect(webToolsSent(['hetzner' => 'glm', 'anthropic' => 'claude-sonnet-5-5']))
            ->toBe(['ai.example.org' => ['read_web_page', 'search_web']]);
    });

    test('changes tools with the provider when the fallback takes over', function () {
        expect(webToolsSent(['anthropic' => 'claude-sonnet-5-5', 'hetzner' => 'glm'], anthropicDown: true))
            ->toBe(['api.anthropic.com' => ['web_fetch', 'web_search'], 'ai.example.org' => ['read_web_page', 'search_web']]);
    });

    test('never opens pages through a provider that ignores the list of sites', function () {
        expect(webToolsSent(['gemini' => 'gemini-3-pro'])['generativelanguage.googleapis.com'])
            ->toContain('read_web_page')->not->toContain('url_context');
    });
});

describe('read_web_page', function () {
    test('gives the text of a page of an allowed site or its subdomains', function (string $url) {
        Http::fake(['*' => Http::response('<html><head><title>Menu &amp; prices</title><style>p{}</style></head><body><script>x()</script><h2>Waffles</h2><p>With <a href="/sugar">sugar</a>.</p></body></html>', 200, ['Content-Type' => 'text/html; charset=utf-8'])]);

        expect(readPage($url))->toContain('# Menu & prices', 'Waffles', '[sugar](/sugar)')->not->toContain('x()', 'p{}');
    })->with(['https://example.org/menu', 'https://www.example.org/menu']);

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

    test('says so when the site fails, and stops after a few pages', function () {
        Http::fake(['https://example.org/gone' => Http::response('', 404), '*' => Http::response('Text.', 200, ['Content-Type' => 'text/plain'])]);

        expect(readPage('https://example.org/gone'))->toContain('answered 404')
            ->and(readPage('https://example.org/', times: 4))->toStartWith('No more pages');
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
