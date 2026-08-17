<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Pages\Tenancy;

use Magicoli\AssistantMcpEngine\Models\Assistant;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Tenancy\RegisterTenant;
use Filament\Schemas\Schema;
use Spatie\Permission\Models\Role;

class RegisterAssistant extends RegisterTenant
{
    public static function getLabel(): string
    {
        return 'Register assistant';
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name'),
            // ...
        ]);
    }

    protected function handleRegistration(array $data): Assistant
    {
        $assistant = Assistant::create($data);

        // Assign the authenticated user to this assistant (team) with a role
        $user = auth()->user();

        // Set the team context for Spatie permissions
        setPermissionsTeamId($assistant->id);

        // First, ensure we have a role for team members
        $role = \Spatie\Permission\Models\Role::firstOrCreate([
            'name' => 'member',
            'guard_name' => 'web',
            'team_id' => $assistant->id,
        ]);

        // Assign the role to the user with the team context
        $user->assignRole($role);

        // Clear the team context
        setPermissionsTeamId(null);

        return $assistant;
    }
}
