<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\Memories\Schemas;

use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Magicoli\AssistantMcpEngine\Models\AssistantMemory;
use Magicoli\AssistantMcpEngine\Support\LocalizedDate;

class MemoryInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->inlineLabel(true)
            ->components([
                Section::make(__('memories.identity'))
                    ->aside()
                    ->schema([
                        TextEntry::make('name')
                            ->label(__('memories.name')),
                        TextEntry::make('slug')
                            ->label(__('memories.slug')),
                        TextEntry::make('category')
                            ->label(__('memories.category'))
                            ->formatStateUsing(fn (string $state): string => __("memories.category_{$state}"))
                            ->badge(),
                        TextEntry::make('created_at')
                            ->label(__('common.created_at'))
                            ->dateTime(LocalizedDate::dateTime()),
                        TextEntry::make('updated_at')
                            ->label(__('common.updated_at'))
                            ->dateTime(LocalizedDate::dateTime()),
                        IconEntry::make('is_active')
                            ->label(__('memories.is_active'))
                            ->trueIcon('ri-checkbox-circle-fill')
                            ->boolean(),
                    ]),
                Section::make(__('memories.ownership'))
                    ->aside()
                    ->schema([
                        TextEntry::make('owner')
                            ->label(__('memories.owner_type'))
                            ->state(fn (AssistantMemory $record): string => $record->owner_assistant_id !== null
                                ? __('memories.owner_type_assistant')
                                : __('memories.owner_type_me'))
                            ->badge(),
                        TextEntry::make('assistant.name')
                            ->label(__('memories.scope'))
                            ->placeholder(__('memories.scope_all_assistants'))
                            ->visible(fn (AssistantMemory $record): bool => $record->owner_assistant_id === null),
                    ]),
                Section::make(__('memories.content'))
                    ->aside()
                    ->inlineLabel(false)
                    ->schema([
                        TextEntry::make('description')
                            ->label(__('memories.description'))
                            ->markdown()
                            ->prose(),
                        TextEntry::make('content')
                            ->label(__('memories.content_field'))
                            ->markdown()
                            ->prose(),
                    ]),
            ]);
    }
}
