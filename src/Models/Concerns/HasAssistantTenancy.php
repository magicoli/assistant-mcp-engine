<?php

namespace Magicoli\AssistantMcpEngine\Models\Concerns;

use Filament\Panel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Magicoli\AssistantMcpEngine\Models\Assistant;

/**
 * A consuming app's User composes this to satisfy AssistantUser's tenancy methods. The composing class
 * must also `use` Spatie\Permission\Traits\HasRoles (for `teams()`) and implement
 * Filament\Models\Contracts\HasTenants: a trait cannot declare either.
 */
trait HasAssistantTenancy
{
    /**
     * Global app administrator — unrelated to Spatie's per-Assistant (team-scoped) roles, which
     * structurally can't express a team-independent role (see model_has_roles' composite primary
     * key). Meant for any app-wide admin check (settings pages, the user list, etc.).
     */
    public function isAdmin(): bool
    {
        // Explicit cast: an in-memory instance where is_admin was never hydrated (unsaved, or
        // mass-assigned — it's deliberately not fillable) has it as null, not false.
        return (bool) $this->is_admin;
    }

    /**
     * Filament's tenants for the App panel are Spatie's teams (config/permission.php, models.team =>
     * Assistant), from HasRoles::teams(). A user with no role under any Assistant sees none; app admins
     * see every Assistant, to diagnose from the inside.
     */
    public function getTenants(Panel $panel): Collection
    {
        return $this->isAdmin() ? Assistant::all() : $this->teams;
    }

    /**
     * Without this, a user could reach another Assistant's data by editing the URL — Filament
     * only auto-scopes resource queries once a tenant is set, it doesn't verify the user
     * actually belongs to it.
     */
    public function canAccessTenant(Model $tenant): bool
    {
        return $this->isAdmin() || $this->teams()->whereKey($tenant)->exists();
    }
}
