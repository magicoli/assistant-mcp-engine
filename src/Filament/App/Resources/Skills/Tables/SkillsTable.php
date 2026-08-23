<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\Skills\Tables;

use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Magicoli\AssistantMcpEngine\Models\AssistantSkill;
use Magicoli\AssistantMcpEngine\Support\LocalizedDate;

class SkillsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(__('skills.name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('description')
                    ->label(__('skills.description'))
                    ->limit(60)
                    ->searchable(),
                TextColumn::make('owner')
                    ->label(__('skills.owner_type'))
                    ->state(fn (AssistantSkill $record): string => $record->owner_assistant_id !== null
                        ? __('skills.owner_type_assistant')
                        : __('skills.owner_type_me'))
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
                Action::make('toggleActive')
                    ->label(fn (AssistantSkill $record): string => $record->is_active ? __('skills.active') : __('skills.inactive'))
                    ->hiddenLabel()
                    ->icon(fn (AssistantSkill $record): string => $record->is_active ? 'ri-toggle-fill' : 'ri-toggle-line')
                    ->color(fn (AssistantSkill $record): string => $record->is_active ? 'success' : 'gray')
                    ->action(fn (AssistantSkill $record) => $record->update(['is_active' => ! $record->is_active])),
                ViewAction::make()->hiddenLabel(),
                EditAction::make()->hiddenLabel(),
                // A quick-glance/quick-toggle row action instead of a static column —
                // Filament has no dedicated "switch" action component, so a button whose
                // own icon/label/color reflect current state is the standard equivalent.
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
