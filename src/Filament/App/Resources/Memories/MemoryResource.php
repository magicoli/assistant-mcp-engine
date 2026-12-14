<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\Memories;

use BackedEnum;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Memories\Pages\CreateMemory;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Memories\Pages\EditMemory;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Memories\Pages\ListMemories;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Memories\Pages\ViewMemory;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Memories\RelationManagers\RevisionsRelationManager;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Memories\Schemas\MemoryForm;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Memories\Schemas\MemoryInfolist;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Memories\Tables\MemoriesTable;
use Magicoli\AssistantMcpEngine\Models\AssistantMemory;

/**
 * A resource of its own, with its own navigation entry: memories are what the assistant learns and
 * saves on its own, skills are human-curated reference content (see AssistantMemory).
 */
class MemoryResource extends Resource
{
    protected static ?string $model = AssistantMemory::class;

    protected static string|BackedEnum|null $navigationIcon = 'ri-brain-line';

    /**
     * AssistantMemory has a relation named assistant(), set on user-owned memories only. With
     * $isScopedToTenant left true, Filament would filter on it and hide every assistant-owned memory:
     * getEloquentQuery() does the scoping instead.
     */
    protected static bool $isScopedToTenant = false;

    public static function getModelLabel(): string
    {
        return __('memories.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('memories.plural_label');
    }

    /**
     * Visible: the memories of the current assistant only, the user's own and, when they administer it,
     * the assistant-owned ones. A plain team member never sees an assistant-owned memory here, though it
     * still applies to their conversations (see AssistantMemory::forContext()).
     */
    public static function getEloquentQuery(): Builder
    {
        $tenant = Filament::getTenant();

        return parent::getEloquentQuery()->where(fn (Builder $query) => $query
            ->where(fn (Builder $q) => $q
                ->where('owner_user_id', auth()->id())
                ->where('assistant_id', $tenant?->getKey()))
            ->when(
                $tenant?->isAdministeredBy(auth()->user()),
                fn (Builder $q) => $q->orWhere('owner_assistant_id', $tenant->getKey()),
            ));
    }

    public static function form(Schema $schema): Schema
    {
        return MemoryForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return MemoryInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return MemoriesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            RevisionsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMemories::route('/'),
            'create' => CreateMemory::route('/create'),
            'view' => ViewMemory::route('/{record}'),
            'edit' => EditMemory::route('/{record}/edit'),
        ];
    }
}
