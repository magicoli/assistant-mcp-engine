<?php

namespace Magicoli\AssistantMcpEngine\Policies;

use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Models\Assistant;

/**
 * Global admins can do everything, and an Assistant's owner can see and edit their own. Members who
 * are not the owner work inside an Assistant without altering it; per-member rights are not designed
 * yet. Auto-discovered by Laravel's Model->Policy naming convention, so no Gate::policy()
 * registration is needed while this class and Assistant share the package.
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
     * Admins and any authenticated user can create an assistant: this also gates the tenant registration
     * page (Filament's RegisterTenant::canView() authorizes 'create' on the tenant model), the only way
     * in for a first assistant.
     */
    public function create(AssistantUser $user): bool
    {
        return true;
    }

    /**
     * Whether the user can update the assistant; also gates the tenant profile page (Filament's
     * EditTenantProfile::canView() authorizes 'update' on the tenant).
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
