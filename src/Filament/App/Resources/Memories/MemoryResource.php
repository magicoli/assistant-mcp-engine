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
 * Deliberately a separate resource from Skills, own nav entry — never merged into or
 * nested under it. Skills are deliberate, human-curated reference content; AssistantMemory is
 * what the assistant learns and saves on its own initiative during conversations. See
 * App\Models\AssistantMemory's own docblock for the full distinction.
 */
class MemoryResource extends Resource
{
    protected static ?string $model = AssistantMemory::class;

    protected static string|BackedEnum|null $navigationIcon = 'ri-brain-line';

    /**
     * AssistantMemory has a relation literally named `assistant()` — but that's the scope
     * restriction on a user-owned memory (see the migration's own comment), not
     * tenancy. Leaving $isScopedToTenant at Filament's default true would NOT throw
     * (unlike MailAccountResource's own documented crash, which has no such relation
     * at all) — it would silently add `where('assistant_id', $tenant->id)` as a global
     * scope on every query here, hiding every assistant-owned memory (their
     * assistant_id is always null) and every "applies to all my assistants" user-owned
     * memory. getEloquentQuery() below does the real, deliberate scoping instead.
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
     * Visible here: the current user's own memories, plus assistant-owned memories for
     * assistants they administer. A plain team member never sees an assistant-owned
     * memory in this resource — it still silently applies to their own conversations
     * (see AssistantMemory::forContext()), same as app-wide SMTP settings apply without every
     * user managing them.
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
