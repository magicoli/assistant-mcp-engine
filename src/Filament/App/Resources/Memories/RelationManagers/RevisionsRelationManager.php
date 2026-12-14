<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\Memories\RelationManagers;

use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Magicoli\AssistantMcpEngine\Models\AssistantMemoryRevision;
use Magicoli\AssistantMcpEngine\Support\LocalizedDate;

/**
 * Every earlier state of a memory, newest first, each one restorable. Read-only otherwise: revisions
 * are written by AssistantMemory itself.
 */
class RevisionsRelationManager extends RelationManager
{
    protected static string $relationship = 'revisions';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('memories.revisions.title');
    }

    protected static function getModelLabel(): ?string
    {
        return __('memories.revisions.label');
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                TextEntry::make('name')
                    ->label(__('memories.name')),
                TextEntry::make('description')
                    ->label(__('memories.description')),
                TextEntry::make('content')
                    ->label(__('memories.content_field'))
                    ->markdown()
                    ->prose(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->description(__('memories.revisions.description'))
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('memories.revisions.replaced_at'))
                    ->dateTime(LocalizedDate::dateTime()),
                TextColumn::make('user.name')
                    ->label(__('memories.revisions.by')),
                TextColumn::make('name')
                    ->label(__('memories.name')),
                TextColumn::make('lines')
                    ->label(__('memories.revisions.lines'))
                    ->state(fn (AssistantMemoryRevision $record): int => substr_count(rtrim($record->content), "\n") + 1)
                    ->numeric(),
                TextColumn::make('characters')
                    ->label(__('memories.revisions.characters'))
                    ->state(fn (AssistantMemoryRevision $record): int => mb_strlen($record->content))
                    ->numeric(),
            ])
            ->recordActions([
                ViewAction::make()->hiddenLabel(),
                Action::make('restoreRevision')
                    ->label(__('memories.revisions.restore'))
                    ->icon('ri-history-line')
                    ->requiresConfirmation()
                    ->modalDescription(__('memories.revisions.restore_confirmation'))
                    ->visible(fn (): bool => $this->getOwnerRecord()->canBeEditedBy(auth()->user()))
                    ->action(fn (AssistantMemoryRevision $record) => $record->restore()),
            ]);
    }
}
