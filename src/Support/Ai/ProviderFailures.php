<?php

namespace Magicoli\AssistantMcpEngine\Support\Ai;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Ai\Events\ProviderFailedOver;
use Throwable;

/**
 * Keeps the failures of the providers that were passed over for the next one, which laravel/ai
 * otherwise only announces, and logs what each provider answered.
 */
class ProviderFailures
{
    /** @var list<Throwable> */
    private array $failures = [];

    /** @var list<string> */
    private array $providers = [];

    public function handle(ProviderFailedOver $event): void
    {
        $this->failures[] = $event->exception;
        $this->providers[] = $event->provider->name();

        Log::error('An AI provider failed, the next one is tried.', [
            'provider' => $event->provider->name(),
            'model' => $event->model,
            'answer' => self::answer($event->exception),
        ]);
    }

    /** A mark to read only the failures that come after it. */
    public function mark(): int
    {
        return count($this->failures);
    }

    public function firstSince(int $mark): ?Throwable
    {
        return $this->failures[$mark] ?? null;
    }

    /** The name of the provider that failed first after the mark, without its per-assistant suffix. */
    public function firstProviderSince(int $mark): ?string
    {
        return isset($this->providers[$mark]) ? preg_replace('/-assistant-\d+$/', '', $this->providers[$mark]) : null;
    }

    /** Why a provider failed, in one word: timeout, credit, access, model, quota, overloaded or other. */
    public static function cause(Throwable $exception): string
    {
        $words = self::answer($exception);

        return match (true) {
            ClassifyAiException::reason($exception) === 'provider_overloaded' => 'overloaded',
            ($kind = ProviderOutage::kind($exception)) !== null => $kind,
            preg_match('/timed out|timeout/i', $words) === 1 => 'timeout',
            default => 'other',
        };
    }

    /**
     * The provider's own answer, which the exception's message cuts short or wraps; with none, the
     * message and its first cause (a timeout, a refused connection).
     */
    public static function answer(Throwable $exception): string
    {
        for ($cause = $exception; $cause; $cause = $cause->getPrevious()) {
            if ($cause instanceof RequestException && $cause->response !== null) {
                return $cause->response->status().' '.Str::limit($cause->response->body(), 2000);
            }
        }

        $cause = $exception->getPrevious()?->getMessage();

        return Str::limit($exception->getMessage().(filled($cause) ? " ({$cause})" : ''), 2000);
    }
}
