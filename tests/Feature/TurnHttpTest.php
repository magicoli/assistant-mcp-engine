<?php

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Magicoli\AssistantMcpEngine\Ai\InWorld\TurnClock;
use Magicoli\AssistantMcpEngine\Ai\InWorld\TurnHttp;

/** A client through TurnHttp whose transport answers with the given queue; returns it and the options each try was sent with. */
function turnClient(array $queue): array
{
    $sent = new ArrayObject;
    $mock = new MockHandler(array_map(fn ($item) => function ($request, $options) use ($item, $sent) {
        $sent->append($options);

        return $item;
    }, $queue));
    $stack = HandlerStack::create($mock);
    $stack->push(TurnHttp::middleware());

    return [new Client(['handler' => $stack]), $sent];
}

function timedOut(string $url): ConnectException
{
    return new ConnectException('cURL error 28: Operation timed out after 60001 milliseconds with 0 bytes received', new Request('POST', $url));
}

describe('requests during an in-world turn', function () {
    beforeEach(function () {
        config(['ai.providers.hetzner.url' => 'https://inference.hetzner.com/v1']);
        app()->instance(TurnClock::class, new TurnClock(microtime(true)));
    });

    test('a model request with no answer in time is tried once more, with a short connect timeout and a wait bounded by the turn', function () {
        [$client, $sent] = turnClient([timedOut('https://inference.hetzner.com/v1/chat/completions'), new Response(200, [], 'ok')]);

        $response = $client->post('https://inference.hetzner.com/v1/chat/completions', ['timeout' => 600]);

        expect((string) $response->getBody())->toBe('ok')
            ->and($sent)->toHaveCount(2)
            ->and($sent[0]['connect_timeout'])->toEqual(5)
            ->and($sent[0]['timeout'])->toBeLessThanOrEqual(170.0)->toBeGreaterThan(160.0);
    });

    test('a second timeout, a tool call, or too little time left goes on to the fallback', function (string $url, int $finishBy, int $tries) {
        config(['assistant-mcp-engine.in_world.finish_by' => $finishBy]);
        [$client, $sent] = turnClient([timedOut($url), timedOut($url), new Response(200)]);

        expect(fn () => $client->post($url))->toThrow(ConnectException::class)
            ->and($sent)->toHaveCount($tries);
    })->with([
        'model, twice' => ['https://inference.hetzner.com/v1/chat/completions', 170, 2],
        'tool call' => ['https://connector.test/mcp', 170, 1],
        'too late' => ['https://inference.hetzner.com/v1/chat/completions', 15, 1],
    ]);

    test('outside a turn nothing changes', function () {
        app()->forgetInstance(TurnClock::class);
        [$client, $sent] = turnClient([timedOut('https://inference.hetzner.com/v1/x'), new Response(200)]);

        expect(fn () => $client->post('https://inference.hetzner.com/v1/x'))->toThrow(ConnectException::class)
            ->and($sent[0])->not->toHaveKey('connect_timeout');
    });
});
