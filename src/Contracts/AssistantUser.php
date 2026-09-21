<?php

namespace Magicoli\AssistantMcpEngine\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What the engine needs from the consuming app's own User model: package code type-hints this instead
 * of a concrete class. A User implements it directly, composing the Concerns\Has* traits for the
 * method bodies.
 *
 * Engine code compares user identity through getAuthIdentifier() (already part of Authenticatable)
 * rather than Eloquent's getKey(), so this interface does not depend on an Eloquent-specific method.
 */
interface AssistantUser extends Authenticatable
{
    public function option(string $key, mixed $default = null): mixed;

    public function isAdmin(): bool;

    public function canAccessTenant(Model $tenant): bool;

    public function mailAccounts(): HasMany;
}
