<?php

namespace Magicoli\AssistantMcpEngine\Policies;

use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Models\Assistant;

/**
 * Stub default (all false) replaced with the safe minimum: global admins can do everything,
 * and an Assistant's owner can see and edit their own. Per-member rights (full vs limited, via
 * Spatie teams) aren't designed yet — this deliberately doesn't guess at that logic. Members
 * who aren't the owner can work inside an Assistant but not alter the Assistant itself.
 *
 * Auto-discovered by Laravel's own Model->Policy namespace convention (swap Models for Policies
 * in the model's own namespace) — no explicit Gate::policy() registration needed, here or in a
 * consuming app, as long as both this class and Assistant live in this same package.
 */
class AssistantPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(AssistantUser $user): bool
    {
        return $user->isAdmin();
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(AssistantUser $user, Assistant $assistant): bool
    {
        if ($user->isAdmin()) {
            return true;
        }
        if ($assistant ?? false) {
            return $this->owns($user, $assistant);
        }

        return false; // debug
    }

    /**
     * Determine whether the user can create models.
     * Admins can create assistants, and any authenticated user can create their own assistant.
     *
     * Any authenticated user, deliberately: this also gates the tenant registration page —
     * Filament's RegisterTenant::canView() authorizes 'create' on the tenant model and 404s
     * otherwise. Restricting it to admins made registering a first assistant impossible for
     * exactly the users who need it, since /app/new was the only way in.
     */
    public function create(AssistantUser $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can update the model.
     *
     * Also gates the tenant profile page — Filament's EditTenantProfile::canView() authorizes
     * 'update' on the tenant and 404s otherwise.
     */
    public function update(AssistantUser $user, Assistant $assistant): bool
    {
        if ($user->isAdmin()) {
            return true;
        }
        if ($assistant ?? false) {
            return $this->owns($user, $assistant);
        }

        return false; // debug
    }

    private function owns(AssistantUser $user, Assistant $assistant): bool
    {
        if ($assistant ?? false) {
            return $assistant->owner_id !== null && $assistant->owner_id === $user->getAuthIdentifier();
        }

        return false;
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(AssistantUser $user, Assistant $assistant): bool
    {
        if ($user->isAdmin()) {
            return true;
        }
        if ($assistant ?? false) {
            return $this->owns($user, $assistant);
        }

        return false; // debug
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(AssistantUser $user, Assistant $assistant): bool
    {
        return $user->isAdmin();
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(AssistantUser $user, Assistant $assistant): bool
    {
        return $user->isAdmin();
    }
}
