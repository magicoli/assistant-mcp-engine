<?php

namespace Magicoli\AssistantMcpEngine\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What the engine needs from a consuming app's own User model — the engine never ships a
 * concrete User (every app already has its own, with its own fields/schema), so package code
 * type-hints this instead of a concrete class. A consumer's User implements it directly; the
 * Concerns\Has* traits in this namespace provide the actual method bodies to compose in.
 *
 * getKey()/getAuthIdentifier(): engine code compares user identity via getAuthIdentifier()
 * (already part of Authenticatable) rather than Eloquent's own getKey() — semantically
 * identical for any real User model (Authenticatable's default getAuthIdentifier()
 * implementation just returns getKey()), but doesn't require this interface to redeclare an
 * Eloquent-specific method it has no other reason to depend on.
 */
interface AssistantUser extends Authenticatable
{
    public function option(string $key, mixed $default = null): mixed;

    public function isAdmin(): bool;

    public function canAccessTenant(Model $tenant): bool;

    public function mailAccounts(): HasMany;
}
