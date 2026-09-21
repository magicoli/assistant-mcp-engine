<?php

namespace Magicoli\AssistantMcpEngine\Concerns;

use Closure;

/**
 * Generic activation mechanism, unaware of tools, mail accounts or MCP: depends() accumulates
 * boolean-returning checks, and three toggles narrow them down.
 *
 * - isMet(): the registered conditions only.
 * - isActive(): isMet() AND the $active flag.
 * - isEnabled(): isActive() AND the $enabled flag.
 *
 * $active and $enabled are public so that unrelated concerns (a dependency chain, an admin switch) can
 * flip them directly. Read $enabled and isActive() separately to tell "explicitly disabled" from
 * "enabled but its dependencies are not met".
 */
trait HasDependency
{
    /** @var array<int, array{condition: Closure(): bool, reason: string|null}> */
    protected array $dependencies = [];

    public bool $active = true;

    public bool $enabled = true;

    public function depends(Closure $condition, ?string $reason = null): static
    {
        $this->dependencies[] = ['condition' => $condition, 'reason' => $reason];

        return $this;
    }

    public function isMet(): bool
    {
        foreach ($this->dependencies as $dependency) {
            if (! call_user_func($dependency['condition'])) {
                return false;
            }
        }

        return true;
    }

    /** The reason for the first unmet dependency, in registration order. */
    public function unmetReason(): ?string
    {
        foreach ($this->dependencies as $dependency) {
            if (! call_user_func($dependency['condition'])) {
                return $dependency['reason'];
            }
        }

        return null;
    }

    /**
     * With $strict = false, skips the registered conditions and checks only the $active flag: a catalog
     * view for a context with no subject to evaluate them against (the Admin dashboard). Real gating
     * (shouldRegister(), tool exposure) never uses it.
     */
    public function isActive(bool $strict = true): bool
    {
        return $strict ? $this->isMet() && $this->active : $this->active;
    }

    public function isEnabled(): bool
    {
        return $this->isActive() && $this->enabled;
    }
}
