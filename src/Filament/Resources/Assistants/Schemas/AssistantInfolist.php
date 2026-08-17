<?php

namespace Magicoli\AssistantMcpEngine\Filament\Resources\Assistants\Schemas;

use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Support\LocalizedDate;
use Filament\Infolists\Components\SpatieMediaLibraryImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class AssistantInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                SpatieMediaLibraryImageEntry::make('avatar')
                    ->label(__('common.avatar'))
                    ->collection(Assistant::AVATAR_COLLECTION)
                    ->circular(),
                TextEntry::make('name')
                    ->label(__('assistants.name')),
                TextEntry::make('owner.name')
                    ->label(__('assistants.owner')),
                TextEntry::make('slug')
                    ->label(__('assistants.slug')),
                TextEntry::make('created_at')
                    ->label(__('common.created_at'))
                    ->dateTime(LocalizedDate::dateTime()),
                TextEntry::make('updated_at')
                    ->label(__('common.updated_at'))
                    ->dateTime(LocalizedDate::dateTime()),
            ]);
    }
}
