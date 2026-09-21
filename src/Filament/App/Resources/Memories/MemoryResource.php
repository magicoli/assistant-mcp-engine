<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\Memories;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Memories\Pages\CreateMemory;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Memories\Pages\EditMemory;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Memories\Pages\ListMemories;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Memories\Pages\ViewMemory;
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
     * AssistantMemory has a relation named assistant(), which is the scope restriction of a user-owned
     * memory, not tenancy. With $isScopedToTenant left true, Filament would add
     * where('assistant_id', $tenant->id) to every query and hide the assistant-owned and all-assistants
     * memories: getEloquentQuery() does the scoping instead.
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
     * Visible: the current user's own memories, and the assistant-owned ones of the assistants they
     * administer. A plain team member never sees an assistant-owned memory here, though it still applies
     * to their conversations (see AssistantMemory::forContext()).
     */
    public static function getEloquentQuery(): Builder
    {
        $userId = auth()->id();

        return parent::getEloquentQuery()->where(function (Builder $query) use ($userId) {
            $query->where('owner_user_id', $userId)
                ->orWhereIn('owner_assistant_id', function (QueryBuilder $q) use ($userId) {
                    // Keep in sync with Assistant::scopeAdministeredBy()/isAdministeredBy() —
                    // same "who administers this assistant" definition, as a raw subquery
                    // for one SQL round trip instead of an eager pluck().
                    $q->select('id')->from('assistants')->where('owner_id', $userId);
                });
        });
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
            //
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
