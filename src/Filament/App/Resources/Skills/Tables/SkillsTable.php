<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\Skills\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Magicoli\AssistantMcpEngine\Models\AssistantSkill;
use Magicoli\AssistantMcpEngine\Support\LocalizedDate;

class SkillsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['assistants', 'ownerAssistant']))
            ->columns([
                TextColumn::make('name')
                    ->label(__('skills.name'))
                    ->searchable()
                    ->sortable(),
                // The current assistant's own list, never the skill's global is_active.
                ToggleColumn::make('applies')
                    ->label(fn (): string => __('skills.applies_to', ['assistant' => Filament::getTenant()->name]))
                    ->state(fn (AssistantSkill $record): bool => $record->appliesTo(Filament::getTenant()))
                    ->disabled(fn (AssistantSkill $record): bool => static::lockedReason($record) !== null)
                    ->tooltip(fn (AssistantSkill $record): ?string => static::lockedReason($record))
                    ->updateStateUsing(function (AssistantSkill $record, ?bool $state): bool {
                        $state
                            ? $record->assistants()->syncWithoutDetaching([Filament::getTenant()->getKey()])
                            : $record->assistants()->detach(Filament::getTenant());

                        return (bool) $state;
                    }),
                TextColumn::make('description')
                    ->label(__('skills.description'))
                    ->limit(60)
                    ->searchable(),
                TextColumn::make('owner')
                    ->label(__('skills.owner_type'))
                    ->state(fn (AssistantSkill $record): string => match ($record->owner_assistant_id) {
                        null => __('skills.owner_type_me'),
                        Filament::getTenant()->getKey() => __('skills.owner_type_assistant'),
                        default => $record->ownerAssistant->name,
                    })
                    ->badge(),
                TextColumn::make('created_at')
                    ->label(__('common.created_at'))
                    ->dateTime(LocalizedDate::dateTime())
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                ViewAction::make()->hiddenLabel(),
                EditAction::make()->hiddenLabel(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    /** Why the current assistant has no say on this skill, null when it has. */
    private static function lockedReason(AssistantSkill $skill): ?string
    {
        return match (true) {
            ! $skill->is_active => __('skills.locked_inactive'),
            $skill->owner_assistant_id === Filament::getTenant()->getKey() => __('skills.locked_own'),
            $skill->owner_assistant_id !== null => __('skills.locked_other', ['assistant' => $skill->ownerAssistant->name]),
            default => null,
        };
    }
}
