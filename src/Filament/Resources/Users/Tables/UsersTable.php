<?php

namespace Magicoli\AssistantMcpEngine\Filament\Resources\Users\Tables;

use Magicoli\AssistantMcpEngine\Support\LocalizedDate;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('avatar_url')
                    ->label(__('common.avatar'))
                    ->disk(config('filament-edit-profile.disk', 'public'))
                    ->circular(),
                TextColumn::make('name')
                    ->label(__('filament-edit-profile::default.name'))
                    ->searchable(),
                TextColumn::make('email')
                    ->label(__('filament-edit-profile::default.email'))
                    ->searchable(),
                TextColumn::make('locale')
                    ->label(__('filament-edit-profile::default.locale'))
                    ->searchable(),
                TextColumn::make('created_at')
                    ->label(__('common.created_at'))
                    ->dateTime(LocalizedDate::dateTime())
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('email_verified_at')
                    ->label(__('users.email_verified_at'))
                    ->dateTime(LocalizedDate::dateTime())
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->label(__('common.updated_at'))
                    ->dateTime(LocalizedDate::dateTime())
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_admin')
                    ->label(__('users.is_admin'))
                    ->trueIcon('ri-checkbox-circle-fill')
                    ->falseIcon(false)
                    ->boolean(),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
