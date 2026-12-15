<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\MailAccounts\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Magicoli\AssistantMcpEngine\Support\LocalizedDate;

class MailAccountsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('label')
                    ->label(__('mail_accounts.label_field'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('type')
                    ->label(__('mail_accounts.type'))
                    ->badge(),
                TextColumn::make('from_address')
                    ->label(__('mail_accounts.from_address'))
                    ->searchable(),
                TextColumn::make('assistants.name')
                    ->label(__('mail_accounts.assistants'))
                    ->badge(),
                TextColumn::make('imap_host')
                    ->label(__('mail_accounts.host'))
                    ->toggleable(isToggledHiddenByDefault: true),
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
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
