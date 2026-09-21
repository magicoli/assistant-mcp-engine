<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\Skills;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Skills\Pages\CreateSkill;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Skills\Pages\EditSkill;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Skills\Pages\ListSkills;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Skills\Pages\ViewSkill;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Skills\Schemas\SkillForm;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Skills\Schemas\SkillInfolist;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Skills\Tables\SkillsTable;
use Magicoli\AssistantMcpEngine\Models\AssistantSkill;

class SkillResource extends Resource
{
    protected static ?string $model = AssistantSkill::class;

    protected static string|BackedEnum|null $navigationIcon = 'ri-file-ai-line';

    /**
     * AssistantSkill has a relation named assistant(), which is the scope restriction of a user-owned
     * skill, not tenancy. With $isScopedToTenant left true, Filament would add
     * where('assistant_id', $tenant->id) to every query and hide the assistant-owned and all-assistants
     * skills: getEloquentQuery() does the scoping instead.
     */
    protected static bool $isScopedToTenant = false;

    public static function getModelLabel(): string
    {
        return __('skills.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('skills.plural_label');
    }

    /**
     * Visible: the current user's own skills, and the assistant-owned ones of the assistants they
     * administer. A plain team member never sees an assistant-owned skill here, though it still applies
     * to their conversations (see AssistantSkill::forContext()).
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
        return SkillForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return SkillInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SkillsTable::configure($table);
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
            'index' => ListSkills::route('/'),
            'create' => CreateSkill::route('/create'),
            'view' => ViewSkill::route('/{record}'),
            'edit' => EditSkill::route('/{record}/edit'),
        ];
    }
}
