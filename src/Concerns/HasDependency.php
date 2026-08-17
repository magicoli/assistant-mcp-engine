<?php

namespace Magicoli\AssistantMcpEngine\Concerns;

use Closure;

/**
 * Generic, domain-agnostic activation mechanism — nothing here knows about tools, mail
 * accounts, or MCP. A condition can be built from anything: $user->status(), another
 * object's own isActive(), the day of the week, whatever a caller closes over. depends()
 * just accumulates boolean-returning checks; isMet()/isActive()/isEnabled() layer three
 * independent toggles on top of them, each one strictly narrower than the last:
 *
 * - isMet(): purely the registered conditions, nothing else.
 * - isActive(): isMet() AND the raw $active flag.
 * - isEnabled(): isActive() AND the raw $enabled flag.
 *
 * $active/$enabled are public on purpose: two unrelated concerns (a dependency chain
 * here, an admin on/off switch elsewhere) need to flip either one directly without this
 * trait knowing who's asking or why. A consumer that needs to tell "explicitly disabled"
 * apart from "enabled but its dependencies aren't met" — two different states a UI might
 * want to render differently — reads $enabled and isActive() separately rather than only
 * the combined isEnabled().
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

    /**
     * The reason for the first unmet dependency, in registration order — good enough
     * for every case this app has today (one condition per dependent), and simpler
     * than deciding how to combine several reasons into one message before anything
     * actually needs that.
     */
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
     * $strict = false skips the registered conditions entirely, checking only the raw
     * $active flag — a "would this be active, ignoring who's asking" catalog view,
     * needed by a context with no meaningful subject for the condition to evaluate
     * against (e.g. the Admin dashboard, not scoped to any one Assistant, showing what
     * the app can do rather than what's active for the admin's own account right now).
     * Real gating (shouldRegister(), actual tool exposure) never uses this — only a
     * consumer explicitly choosing to ignore dependencies for display purposes should.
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
