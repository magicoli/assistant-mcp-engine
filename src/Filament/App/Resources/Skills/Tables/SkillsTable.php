<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\Skills\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Magicoli\AssistantMcpEngine\Models\AssistantSkill;
use Magicoli\AssistantMcpEngine\Support\LocalizedDate;

class SkillsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['roles', 'ownerAssistant']))
            ->columns([
                TextColumn::make('name')
                    ->label(__('skills.name'))
                    ->searchable()
                    ->sortable(),
                // Read only: an assistant gets a skill through its roles.
                IconColumn::make('applies')
                    ->label(fn (): string => __('skills.applies_to', ['assistant' => Filament::getTenant()->name]))
                    ->state(fn (AssistantSkill $record): bool => $record->appliesTo(Filament::getTenant()))
                    ->boolean()
                    ->tooltip(fn (AssistantSkill $record): string => static::lockedReason($record)),
                TextColumn::make('roles.name')
                    ->label(__('roles.plural_label'))
                    ->badge(),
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

    /** Why the current assistant uses this skill or not. */
    private static function lockedReason(AssistantSkill $skill): string
    {
        return match (true) {
            ! $skill->is_active => __('skills.locked_inactive'),
            $skill->owner_assistant_id === Filament::getTenant()->getKey() => __('skills.locked_own'),
            $skill->owner_assistant_id !== null => __('skills.locked_other', ['assistant' => $skill->ownerAssistant->name]),
            default => __('skills.through_roles'),
        };
    }
}
