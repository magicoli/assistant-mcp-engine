<?php

namespace Magicoli\AssistantMcpEngine\Ai\InWorld;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Promise\Create;
use Illuminate\Support\Facades\Log;
use Psr\Http\Message\RequestInterface;

/**
 * Timeouts of the HTTP requests made during an in-world turn (see config 'assistant-mcp-engine.in_world'):
 * a short wait to connect, a wait for the answer bounded by the turn's 'finish_by', and one more try
 * of a model request that timed out while the turn still has time. Inactive outside a turn.
 */
final class TurnHttp
{
    /** Guzzle middleware, registered once per application with Http::globalMiddleware(). */
    public static function middleware(): callable
    {
        return fn (callable $handler): callable => function (RequestInterface $request, array $options) use ($handler) {
            if (! app()->bound(TurnClock::class)) {
                return $handler($request, $options);
            }

            $clock = app(TurnClock::class);

            $send = function (bool $retried) use (&$send, $handler, $request, $options, $clock) {
                $left = max(1, $clock->secondsUntilFinish());
                $options['connect_timeout'] = min((float) config('assistant-mcp-engine.in_world.connect_timeout', 5), $left);
                $options['timeout'] = min((float) ($options['timeout'] ?? $left) ?: $left, $left);

                return $handler($request, $options)->then(null, function ($reason) use ($send, $retried, $request, $clock) {
                    if ($retried || ! self::retries($reason, $request, $clock)) {
                        return Create::rejectionFor($reason);
                    }

                    Log::warning('A model request got no answer in time; it is tried once more.', [
                        'host' => $request->getUri()->getHost(),
                        'elapsed' => (int) $clock->elapsed(),
                    ]);

                    return $send(true);
                });
            };

            return $send(false);
        };
    }

    /** A model request that waited for its answer too long, with enough of the turn left for another try. */
    private static function retries(mixed $reason, RequestInterface $request, TurnClock $clock): bool
    {
        return $reason instanceof ConnectException
            && str_contains($reason->getMessage(), 'Operation timed out')
            && in_array($request->getUri()->getHost(), self::modelHosts(), true)
            && ! $clock->outOfTime()
            && $clock->secondsUntilFinish() >= (int) config('assistant-mcp-engine.in_world.retry_min', 20);
    }

    /** Hosts of the configured AI providers: the only requests tried again (a tool call may have acted). */
    private static function modelHosts(): array
    {
        return collect(config('ai.providers', []))
            ->map(fn ($provider): ?string => is_array($provider) && filled($provider['url'] ?? null) ? parse_url($provider['url'], PHP_URL_HOST) : null)
            ->push('openrouter.ai')
            ->filter()->unique()->values()->all();
    }
}
