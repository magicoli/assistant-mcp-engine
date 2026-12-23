<?php

namespace Magicoli\AssistantMcpEngine\Jobs\Ai;

use Laravel\Ai\Jobs\BroadcastAgent;
use Laravel\Ai\Streaming\Events\Error;
use Magicoli\AssistantMcpEngine\Ai\Agents\PersonalAssistant;
use Magicoli\AssistantMcpEngine\Support\Ai\ClassifyAiException;
use Throwable;

use function Laravel\Ai\ulid;

/**
 * BroadcastAgent::failed() discards the real exception and broadcasts a generic message. This
 * override classifies it (see ClassifyAiException) and sends the result as metadata.reason on the same
 * 'stream_failed' event; Chat's onStreamFailed() picks a translated message from it.
 *
 * $tries and backoff() retry a rate limit or an overload a couple of times, only when $provider names
 * more than one provider (Chat's failover pair): laravel/ai's stream() walks that whole array in one
 * execution, so a retry re-tries the chain. With a single provider a retry would hit the same limit,
 * so it fails at once.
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
        $since = $this->agent instanceof PersonalAssistant ? $this->agent->lastMessageId() : null;

        try {
            parent::handle();
        } catch (Throwable $exception) {
            $isFailoverable = in_array(ClassifyAiException::reason($exception), ['rate_limited', 'provider_overloaded'], true);
            $isLastTry = ! $isFailoverable || ! $this->hasMultipleProviders() || $this->attempts() >= $this->tries;

            if ($isLastTry && $this->agent instanceof PersonalAssistant && is_string($this->prompt)) {
                $this->agent->keepUnanswered($this->prompt, $this->attachments, $since);
            }

            if (! $isFailoverable || ! $this->hasMultipleProviders()) {
                // $this->fail() handles the exception here and never propagates it to Worker::runJob(), the only
                // place that calls report() on a queue job's exception: report it explicitly, or nothing reaches the
                // log.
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
