<?php

namespace Magicoli\AssistantMcpEngine\Jobs\Ai;

use Magicoli\AssistantMcpEngine\Support\Ai\ClassifyAiException;
use Laravel\Ai\Jobs\BroadcastAgent;
use Laravel\Ai\Streaming\Events\Error;
use Throwable;

use function Laravel\Ai\ulid;

/**
 * BroadcastAgent's own failed() discards the real exception and always broadcasts one
 * hardcoded generic message — this override classifies it first (see ClassifyAiException) and
 * carries the result as metadata.reason on the SAME broadcast event name ('stream_failed' —
 * StreamEvent::broadcast() uses `type` as the wire event name itself, so changing it would
 * silently stop the frontend's existing Echo listener from ever catching this). Chat's own
 * onStreamFailed() reads that reason to pick a specific, translated message; a null reason (an
 * exception this app doesn't recognise) falls back to the same generic message BroadcastAgent
 * always showed.
 *
 * $tries/backoff() retry a rate limit or provider overload a couple of times, short delay — but
 * only when $provider actually names more than one provider (Chat's own failover pair; see
 * providersWithFailover()). laravel/ai's own stream() already walks that whole array within a
 * SINGLE execution (Promptable::iterateProvidersWithFailover()), so a retried job re-tries the
 * WHOLE chain, not the provider that just failed — genuinely transient (confirmed live: a plain
 * follow-up message right after one of these succeeded instantly). With only one provider
 * configured, there's nothing to fail over to: retrying would just hit the SAME rate-limited
 * provider again, so it fails immediately instead — see handle()'s own hasMultipleProviders().
 * Every OTHER failure (a bad key, no credits, a real bug) also fails on the first attempt;
 * retrying those would just wait around to fail the exact same way again.
 */
class ClassifyingBroadcastAgent extends BroadcastAgent
{
    public int $tries = 3;

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [3, 6];
    }

    public function handle(): void
    {
        try {
            parent::handle();
        } catch (Throwable $exception) {
            $isFailoverable = in_array(ClassifyAiException::reason($exception), ['rate_limited', 'provider_overloaded'], true);

            if (! $isFailoverable || ! $this->hasMultipleProviders()) {
                // $this->fail() handles the exception entirely within this method — it never
                // propagates back out to Worker::runJob(), which is the ONLY place that calls
                // report() on a queue job's exception (confirmed by reading vendor/laravel/
                // framework's own Worker::runJob()/handleJobException()). Without this, a
                // failure here reached the user as a generic "something went wrong" with
                // nothing in storage/logs/laravel.log to explain why — confirmed live: an SSL
                // trust error on the broadcast call left no trace anywhere.
                report($exception);

                $this->fail($exception);

                return;
            }

            throw $exception;
        }
    }

    /**
     * Whether $provider (inherited from BroadcastAgent) names an actual failover chain, rather
     * than a single provider (explicit or the agent's own implicit default) — see this class's
     * own docblock for why that's what decides whether a job-level retry can help at all.
     */
    private function hasMultipleProviders(): bool
    {
        return is_array($this->provider) && count($this->provider) > 1;
    }

    public function failed(Throwable $exception): void
    {
        (new Error(
            id: ulid(),
            type: 'stream_failed',
            message: 'The stream failed.',
            recoverable: false,
            timestamp: time(),
            metadata: ['reason' => ClassifyAiException::reason($exception)],
        ))->withInvocationId($this->invocationId)
            ->broadcastNow($this->channels);
    }
}
