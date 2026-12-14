<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\Skills\Schemas;

use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Magicoli\AssistantMcpEngine\Models\AssistantSkill;
use Magicoli\AssistantMcpEngine\Support\LocalizedDate;

class SkillInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->inlineLabel(true)
            ->components([
                Section::make(__('skills.identity'))
                    ->aside()
                    ->schema([
                        TextEntry::make('name')
                            ->label(__('skills.name')),
                        TextEntry::make('slug')
                            ->label(__('skills.slug')),
                        TextEntry::make('created_at')
                            ->label(__('common.created_at'))
                            ->dateTime(LocalizedDate::dateTime()),
                        TextEntry::make('updated_at')
                            ->label(__('common.updated_at'))
                            ->dateTime(LocalizedDate::dateTime()),
                        IconEntry::make('is_active')
                            ->label(__('skills.is_active'))
                            ->trueIcon('ri-checkbox-circle-fill')
                            ->boolean(),
                    ]),
                Section::make(__('skills.ownership'))
                    ->aside()
                    ->schema([
                        TextEntry::make('owner')
                            ->label(__('skills.owner_type'))
                            ->state(fn (AssistantSkill $record): string => $record->owner_assistant_id !== null
                                ? __('skills.owner_type_assistant')
                                : __('skills.owner_type_me'))
                            ->badge(),
                        TextEntry::make('assistants.name')
                            ->label(__('skills.scope'))
                            ->badge()
                            ->placeholder(__('skills.scope_all_assistants'))
                            ->visible(fn (AssistantSkill $record): bool => $record->owner_assistant_id === null),
                    ]),
                // Markdown, not plain text: a skill's content is authored as markdown
                // (headings, lists, emphasis) — plain text collapses every newline,
                // turning a real document into one dense, unreadable block.
                Section::make(__('skills.content'))
                    ->aside()
                    ->inlineLabel(false)
                    ->schema([
                        TextEntry::make('description')
                            ->label(__('skills.description'))
                            ->markdown()
                            ->prose(),
                        TextEntry::make('content')
                            ->label(__('skills.content_field'))
                            ->markdown()
                            ->prose(),
                    ]),
            ]);
    }
}
