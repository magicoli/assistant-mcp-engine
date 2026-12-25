<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\Roles;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Roles\Pages\CreateRole;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Roles\Pages\EditRole;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Roles\Pages\ListRoles;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Roles\Schemas\RoleForm;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Roles\Tables\RolesTable;
use Magicoli\AssistantMcpEngine\Models\AssistantRole;

/**
 * The current user's own roles. A role is given to assistants on their page; its assistants are not
 * tenancy, so the scoping is done by getEloquentQuery().
 */
class RoleResource extends Resource
{
    protected static ?string $model = AssistantRole::class;

    protected static string|BackedEnum|null $navigationIcon = 'ri-user-star-line';

    protected static bool $isScopedToTenant = false;

    public static function getModelLabel(): string
    {
        return __('roles.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('roles.plural_label');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('owner_user_id', auth()->id());
    }

    public static function form(Schema $schema): Schema
    {
        return RoleForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return RolesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRoles::route('/'),
            'create' => CreateRole::route('/create'),
            'edit' => EditRole::route('/{record}/edit'),
        ];
    }
}
