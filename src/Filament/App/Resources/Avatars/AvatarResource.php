<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\Avatars;

use BackedEnum;
use Filament\Resources\Pages\Page;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Avatars\Pages\AvatarViewer;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Avatars\Pages\CreateAvatar;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Avatars\Pages\EditAvatar;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Avatars\Pages\ListAvatars;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Avatars\Schemas\AvatarForm;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Avatars\Tables\AvatarsTable;
use Magicoli\AssistantMcpEngine\Filament\Concerns\HasCountAwareNavigationLabel;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;

class AvatarResource extends Resource
{
    use HasCountAwareNavigationLabel;

    protected static ?string $model = AssistantAvatar::class;

    protected static string|BackedEnum|null $navigationIcon = 'ri-user-smile-line';

    protected static ?string $recordTitleAttribute = 'full_name';

    /**
     * The panel's tenant is not always the Assistant (see config('assistant-mcp-engine.tenant_model')):
     * Filament's own tenant scope would look for a relation named after the tenant model.
     * getEloquentQuery() scopes by Assistant::current() instead.
     */
    protected static bool $isScopedToTenant = false;

    public static function getModelLabel(): string
    {
        return __('avatars.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('avatars.plural_label');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('assistant_id', Assistant::current()?->getKey());
    }

    public static function form(Schema $schema): Schema
    {
        return AvatarForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return AvatarsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAvatars::route('/'),
            'create' => CreateAvatar::route('/create'),
            'edit' => EditAvatar::route('/{record}/edit'),
            'viewer' => AvatarViewer::route('/{record}/viewer'),
        ];
    }

    public static function getRecordSubNavigation(Page $page): array
    {
        return $page->generateNavigationItems([EditAvatar::class, AvatarViewer::class]);
    }
}
