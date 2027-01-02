<?php

namespace Magicoli\AssistantMcpEngine\Ai\Middleware;

use Closure;
use Laravel\Ai\Ai;
use Laravel\Ai\Contracts\Providers\SupportsWebSearch;
use Laravel\Ai\PendingStep;
use Laravel\Ai\Providers\Tools\WebSearch;
use Magicoli\AssistantMcpEngine\Ai\Tools\SearchWeb;

/**
 * A turn carries both ways to search the web: its provider's own and the engine's. At each step, only the
 * one that suits the provider answering now is kept, so the search never depends on the other models set
 * for the assistant, and stays when the fallback takes over. The engine's stays when it came alone.
 */
class WebSearchAccess
{
    public function handle(PendingStep $step, Closure $next): mixed
    {
        $both = collect($step->tools)->contains(fn (mixed $tool): bool => $tool instanceof WebSearch);
        $searches = $both && rescue(fn (): bool => Ai::textProvider($step->provider) instanceof SupportsWebSearch, false, report: false);

        return $next($step->withTools(array_filter($step->tools, fn (mixed $tool): bool => match (true) {
            $tool instanceof WebSearch => $searches,
            $tool instanceof SearchWeb => ! $searches,
            default => true,
        })));
    }
}
