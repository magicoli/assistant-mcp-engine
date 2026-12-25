<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\Roles\Schemas;

use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;
use Magicoli\AssistantMcpEngine\Models\AssistantSkill;
use Magicoli\AssistantMcpEngine\Models\McpTool;

class RoleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->inlineLabel(true)
            ->components([
                Section::make(__('roles.identity'))
                    ->aside()
                    ->schema([
                        TextInput::make('name')
                            ->label(__('roles.name'))
                            ->required()
                            ->maxLength(255)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (Get $get, Set $set, ?string $state): void {
                                if (blank($get('slug'))) {
                                    $set('slug', Str::slug($state ?? ''));
                                }
                            }),
                        TextInput::make('slug')
                            ->label(__('roles.slug'))
                            ->required()
                            ->alphaDash()
                            ->unique(
                                table: 'assistant_roles',
                                ignoreRecord: true,
                                modifyRuleUsing: fn (Unique $rule): Unique => $rule->where('owner_user_id', auth()->id()),
                            ),
                        Textarea::make('description')
                            ->label(__('roles.description'))
                            ->autosize(),
                    ]),
                Section::make(__('roles.content'))
                    ->aside()
                    ->inlineLabel(false)
                    ->schema([
                        CheckboxList::make('skills')
                            ->label(__('roles.skills'))
                            ->helperText(__('roles.skills_helper'))
                            ->relationship(
                                'skills',
                                'name',
                                modifyQueryUsing: fn (Builder $query): Builder => $query
                                    ->where('assistant_skills.owner_user_id', auth()->id())
                                    ->orderBy('assistant_skills.name'),
                            )
                            ->getOptionDescriptionFromRecordUsing(fn (AssistantSkill $record): string => $record->description)
                            ->bulkToggleable()
                            ->columns(2),
                    ]),
                Section::make(__('roles.tools'))
                    ->description(__('roles.tools_helper'))
                    ->aside()
                    ->inlineLabel(false)
                    ->schema(static::toolLists()),
            ]);
    }

    /**
     * One list per tool family, filled and saved by the Create/Edit pages (see RoleTools): the role's tools,
     * the "always" ones aside, which every assistant gets.
     *
     * @return list<CheckboxList>
     */
    private static function toolLists(): array
    {
        return McpTool::query()
            ->where('always', false)
            ->orderBy('name')
            ->get()
            ->groupBy(fn (McpTool $tool): string => $tool->family ?? McpTool::NO_FAMILY)
            ->sortKeys()
            ->map(fn ($tools, string $family): CheckboxList => CheckboxList::make("tool_families.{$family}")
                ->label(McpTool::familyLabel($family))
                ->options($tools->pluck('name', 'id')->all())
                ->bulkToggleable()
                ->columns(3)
                ->dehydrated(false))
            ->values()
            ->all();
    }
}
