<?php

namespace Magicoli\AssistantMcpEngine\Tests\Fixtures;

use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Models\Concerns\HasAssistantTenancy;
use Magicoli\AssistantMcpEngine\Models\Concerns\HasCascadingOptions;
use Magicoli\AssistantMcpEngine\Models\Concerns\HasMailAccounts;
use Spatie\Permission\Traits\HasRoles;

/**
 * The host app's User, as the engine expects it: AssistantUser plus Filament tenancy.
 */
class User extends Authenticatable implements AssistantUser, FilamentUser, HasTenants
{
    use HasApiTokens;
    use HasAssistantTenancy;
    use HasCascadingOptions;

    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasMailAccounts;
    use HasRoles;

    protected $table = 'users';

    protected $guarded = [];

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'options' => 'array',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return true;
    }
}
