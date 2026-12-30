<?php

namespace Magicoli\AssistantMcpEngine\Ai\Middleware;

use Closure;
use Laravel\Ai\Ai;
use Laravel\Ai\Contracts\Providers\SupportsWebSearch;
use Laravel\Ai\PendingStep;
use Laravel\Ai\Providers\Tools\WebFetch;
use Laravel\Ai\Providers\Tools\WebSearch;
use Magicoli\AssistantMcpEngine\Ai\Tools\ReadWebPage;
use Magicoli\AssistantMcpEngine\Ai\Tools\SearchWeb;
use Magicoli\AssistantMcpEngine\Support\WebFetchAccess;

/**
 * A turn carries both ways to read and search the web: its provider's own and the engine's. At each step,
 * only the one that suits the provider answering now is kept, so the web never depends on the other
 * models set for the assistant, and stays when the fallback takes over.
 */
class WebAccess
{
    public function handle(PendingStep $step, Closure $next): mixed
    {
        $fetches = WebFetchAccess::native($step->provider);
        $searches = rescue(fn (): bool => Ai::textProvider($step->provider) instanceof SupportsWebSearch, false, report: false);

        return $next($step->withTools(array_filter($step->tools, fn (mixed $tool): bool => match (true) {
            $tool instanceof WebFetch => $fetches,
            $tool instanceof ReadWebPage => ! $fetches,
            $tool instanceof WebSearch => $searches,
            $tool instanceof SearchWeb => ! $searches,
            default => true,
        })));
    }
}
