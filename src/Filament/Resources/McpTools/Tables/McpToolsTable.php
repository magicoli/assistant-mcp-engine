<?php

namespace Magicoli\AssistantMcpEngine\Filament\Resources\McpTools\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Magicoli\AssistantMcpEngine\Models\McpTool;

class McpToolsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('roles'))
            ->defaultSort('name')
            ->defaultGroup('family')
            ->columns([
                TextColumn::make('name')
                    ->label(__('mcp_tools.name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('family')
                    ->label(__('mcp_tools.family'))
                    ->formatStateUsing(fn (?string $state): string => McpTool::familyLabel($state))
                    ->placeholder(McpTool::familyLabel(null))
                    ->sortable(),
                ToggleColumn::make('always')
                    ->label(__('mcp_tools.always')),
                ToggleColumn::make('for_visitors')
                    ->label(__('mcp_tools.for_visitors')),
                TextColumn::make('roles.name')
                    ->label(__('roles.plural_label'))
                    ->badge(),
                TextColumn::make('server')
                    ->label(__('mcp_tools.server'))
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->groups([
                Group::make('family')
                    ->label(__('mcp_tools.family'))
                    ->getTitleFromRecordUsing(fn (McpTool $record): string => McpTool::familyLabel($record->family)),
            ])
            ->filters([
                SelectFilter::make('family')
                    ->label(__('mcp_tools.family'))
                    ->options(fn (): array => McpTool::families()),
            ])
            ->recordActions([
                EditAction::make()->hiddenLabel(),
            ]);
    }
}
