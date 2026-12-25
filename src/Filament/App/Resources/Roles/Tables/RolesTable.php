<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\Roles\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class RolesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['skills', 'assistants'])->withCount('tools'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label(__('roles.name'))
                    ->description(fn ($record): ?string => $record->description)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('skills.name')
                    ->label(__('roles.skills'))
                    ->badge(),
                TextColumn::make('tools_count')
                    ->label(__('roles.tools'))
                    ->numeric(),
                TextColumn::make('assistants.name')
                    ->label(__('roles.used_by'))
                    ->badge()
                    ->placeholder(__('roles.used_by_none')),
            ])
            ->recordActions([
                EditAction::make()->hiddenLabel(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
