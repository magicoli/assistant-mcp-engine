<?php

namespace Magicoli\AssistantMcpEngine\Ai\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Magicoli\AssistantMcpEngine\Support\FoundLinks;
use RuntimeException;
use Stringable;
use Throwable;

/**
 * Searches the web for a model whose provider has no web search of its own (see WebAccess), through
 * TinyFish's MCP server, which needs no key for a search. It gives titles, addresses and extracts only, and
 * keeps the addresses for an assistant that may open what it finds.
 */
class SearchWeb implements Tool
{
    private const MAX_RESULTS = 10;

    private int $searches = 0;

    public function __construct(private readonly int $max, private readonly ?FoundLinks $found = null) {}

    public function name(): string
    {
        return 'search_web';
    }

    public function description(): Stringable|string
    {
        return (string) config('prompts.search_web');
    }

    public function schema(JsonSchema $schema): array
    {
        return ['query' => $schema->string()->description('What to search for. Never personal or private data.')->required()];
    }

    public function handle(Request $request): Stringable|string
    {
        if (++$this->searches > $this->max) {
            return "No more searches in this answer (at most {$this->max}): answer with what you have.";
        }

        try {
            return $this->search(Str::limit(trim((string) $request->string('query')), 500, ''));
        } catch (Throwable $exception) {
            return 'The search did not work: '.Str::limit($exception->getMessage(), 300);
        }
    }

    private function search(string $query): string
    {
        $body = Http::connectTimeout(5)
            ->timeout(20)
            ->accept('application/json, text/event-stream')
            ->withHeaders(['X-TinyFish-Access-Mode' => 'keyless'])
            ->post(config('assistant-mcp-engine.web_search.url'), [
                'jsonrpc' => '2.0',
                'id' => 1,
                'method' => 'tools/call',
                'params' => ['name' => 'search', 'arguments' => ['query' => $query]],
            ])
            ->throw()
            ->body();

        // The answer comes as plain JSON or as an event stream whose last data line holds it.
        $json = preg_match_all('/^data:\s*(.+)$/m', $body, $lines) ? end($lines[1]) : $body;
        $answer = json_decode($json, true);
        $text = $answer['result']['content'][0]['text'] ?? null;

        if (! is_string($text) || ($answer['result']['isError'] ?? false)) {
            throw new RuntimeException($answer['error']['message'] ?? $text ?? 'no answer from the search service.');
        }

        $found = collect(json_decode($text, true)['results'] ?? [])->take(self::MAX_RESULTS);
        $this->found?->keep($found->pluck('url')->filter(fn (mixed $url): bool => is_string($url)));

        $results = $found
            ->map(fn (array $result): string => trim('- '.($result['title'] ?? '')."\n  ".($result['url'] ?? '')."\n  ".Str::squish($result['snippet'] ?? '')));

        return $results->isEmpty() ? 'No result.' : $results->implode("\n");
    }
}
