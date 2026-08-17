<?php

namespace Magicoli\AssistantMcpEngine\Filament\Resources\Users;

use Magicoli\AssistantMcpEngine\Filament\Resources\Users\Pages\CreateUser;
use Magicoli\AssistantMcpEngine\Filament\Resources\Users\Pages\EditUser;
use Magicoli\AssistantMcpEngine\Filament\Resources\Users\Pages\ListUsers;
use Magicoli\AssistantMcpEngine\Filament\Resources\Users\Pages\ViewUser;
use Magicoli\AssistantMcpEngine\Filament\Resources\Users\Schemas\UserForm;
use Magicoli\AssistantMcpEngine\Filament\Resources\Users\Schemas\UserInfolist;
use Magicoli\AssistantMcpEngine\Filament\Resources\Users\Tables\UsersTable;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class UserResource extends Resource
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-users'; // Heroicon::OutlinedUsers;

    /**
     * The engine never owns a concrete User model — see AssistantUser's own docblock. Same
     * config('auth.providers.users.model') resolution as Assistant::owner()/members().
     */
    public static function getModel(): string
    {
        return config('auth.providers.users.model');
    }

    public static function getModelLabel(): string
    {
        return __('users.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('users.plural_label');
    }

    public static function form(Schema $schema): Schema
    {
        return UserForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return UserInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return UsersTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'view' => ViewUser::route('/{record}'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
