<?php

namespace Magicoli\AssistantMcpEngine\Filament\Resources\Assistants\Schemas;

use Magicoli\AssistantMcpEngine\Filament\Concerns\AiProviderModelFields;
use Magicoli\AssistantMcpEngine\Filament\Concerns\AssistantContextFields;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class AssistantForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->inlineLabel()
            ->components([
                SpatieMediaLibraryFileUpload::make('avatar')
                    ->label(__('common.avatar'))
                    ->collection(Assistant::AVATAR_COLLECTION)
                    ->avatar()
                    ->image(),
                TextInput::make('name')
                    ->label(__('assistants.name'))
                    ->required(),
                AssistantContextFields::slug(),
                Select::make('owner_id')
                    ->label(__('assistants.owner'))
                    ->relationship('owner', 'name')
                    ->searchable()
                    ->preload(),
                ...AiProviderModelFields::make(
                    'options.ai.default',
                    'options.ai.model',
                    'options.ai.models',
                    __('assistants.profile.ai_provider_helper'),
                    'user',
                ),
                AssistantContextFields::timezone('options.timezone', 'user'),
                AssistantContextFields::notes('options.ai.notes'),
            ]);
    }
}
