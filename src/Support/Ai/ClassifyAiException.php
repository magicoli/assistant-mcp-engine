<?php

namespace Magicoli\AssistantMcpEngine\Support\Ai;

use Illuminate\Http\Client\RequestException;
use Laravel\Ai\Exceptions\InsufficientCreditsException;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Throwable;

/**
 * Maps a caught AI-provider failure to one of a few translated reasons (lang/{locale}/chat.php
 * 'stream_failed_*'). Only laravel/ai's FailoverableException family is typed (rate limit, overload,
 * credits); an auth failure is inferred from the RequestException's status code. Anything else returns
 * null, the generic message.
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
