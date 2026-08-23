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
     * AssistantSkill has a relation literally named `assistant()` — but that's the scope
     * restriction on a user-owned skill (see the migration's own comment), not
     * tenancy. Leaving $isScopedToTenant at Filament's default true would NOT throw
     * (unlike MailAccountResource's own documented crash, which has no such relation
     * at all) — it would silently add `where('assistant_id', $tenant->id)` as a global
     * scope on every query here, hiding every assistant-owned skill (their
     * assistant_id is always null) and every "applies to all my assistants" user-owned
     * skill. getEloquentQuery() below does the real, deliberate scoping instead.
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
     * Visible here: the current user's own skills, plus assistant-owned skills for
     * assistants they administer. A plain team member never sees an assistant-owned
     * skill in this resource — it still silently applies to their own conversations
     * (see AssistantSkill::forContext()), same as app-wide SMTP settings apply without every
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
