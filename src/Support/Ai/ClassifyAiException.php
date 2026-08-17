<?php

namespace Magicoli\AssistantMcpEngine\Support\Ai;

use Illuminate\Http\Client\RequestException;
use Laravel\Ai\Exceptions\InsufficientCreditsException;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Throwable;

/**
 * Maps a caught AI-provider failure to one of a small, translated set of reasons — see
 * lang/*\/chat.php's own 'stream_failed_*' keys. Only laravel/ai's own FailoverableException
 * family is reliably typed (rate limit/overload/credits); an auth failure has no dedicated
 * exception in the package at all, so it's inferred from the raw RequestException's status
 * code instead. Anything else (a network failure, a bug, an unrecognised status) falls through
 * to null — the pre-existing generic message — this never invents a category it isn't
 * confident about.
 */
class ClassifyAiException
{
    public static function reason(Throwable $exception): ?string
    {
        return match (true) {
            $exception instanceof RateLimitedException => 'rate_limited',
            $exception instanceof ProviderOverloadedException => 'provider_overloaded',
            $exception instanceof InsufficientCreditsException => 'insufficient_credits',
            $exception instanceof RequestException
                && $exception->response !== null
                && in_array($exception->response->status(), [401, 403], true) => 'auth_failed',
            default => null,
        };
    }
}
