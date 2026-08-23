<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\Memories\Tables;

use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Magicoli\AssistantMcpEngine\Models\AssistantMemory;
use Magicoli\AssistantMcpEngine\Support\LocalizedDate;

class MemoriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(__('memories.name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('category')
                    ->label(__('memories.category'))
                    ->formatStateUsing(fn (string $state): string => __("memories.category_{$state}"))
                    ->badge()
                    ->sortable(),
                TextColumn::make('description')
                    ->label(__('memories.description'))
                    ->limit(60)
                    ->searchable(),
                TextColumn::make('owner')
                    ->label(__('memories.owner_type'))
                    ->state(fn (AssistantMemory $record): string => $record->owner_assistant_id !== null
                        ? __('memories.owner_type_assistant')
                        : __('memories.owner_type_me'))
                    ->badge(),
                TextColumn::make('created_at')
                    ->label(__('common.created_at'))
                    ->dateTime(LocalizedDate::dateTime())
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('category')
                    ->label(__('memories.category'))
                    ->options([
                        'user' => __('memories.category_user'),
                        'topics' => __('memories.category_topics'),
                        'projects' => __('memories.category_projects'),
                        'people' => __('memories.category_people'),
                    ]),
            ])
            ->recordActions([
                // A quick-glance/quick-toggle row action instead of a static column —
                // Filament has no dedicated "switch" action component, so a button whose
                // own icon/label/color reflect current state is the standard equivalent.
                Action::make('toggleActive')
                    ->label(fn (AssistantMemory $record): string => $record->is_active ? __('memories.active') : __('memories.inactive'))
                    ->hiddenLabel()
                    ->icon(fn (AssistantMemory $record): string => $record->is_active ? 'ri-toggle-fill' : 'ri-toggle-line')
                    ->color(fn (AssistantMemory $record): string => $record->is_active ? 'success' : 'gray')
                    ->action(fn (AssistantMemory $record) => $record->update(['is_active' => ! $record->is_active])),
                ViewAction::make()->hiddenLabel(),
                EditAction::make()->hiddenLabel(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
