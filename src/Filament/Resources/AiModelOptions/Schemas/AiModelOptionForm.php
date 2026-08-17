<?php

namespace Magicoli\AssistantMcpEngine\Filament\Resources\AiModelOptions\Schemas;

use Magicoli\AssistantMcpEngine\Support\AiModelCatalog;
use Magicoli\AssistantMcpEngine\Support\AiProviderOptions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class AiModelOptionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->inlineLabel(true)
            ->components([
                Select::make('provider')
                    ->label(__('common.ai_provider'))
                    ->options(AiProviderOptions::options())
                    ->native(false)
                    ->live()
                    ->required()
                    ->afterStateUpdated(fn (Set $set) => $set('model', null)),
                Select::make('model')
                    ->label(__('common.model'))
                    ->options(fn (Get $get): array => filled($get('provider'))
                        ? AiModelCatalog::forProvider($get('provider'))
                        : [])
                    ->searchable()
                    ->native(false)
                    ->required()
                    ->disabled(fn (Get $get): bool => blank($get('provider'))),
                TextInput::make('label')
                    ->label(__('ai_model_options.label_field'))
                    ->placeholder(__('ai_model_options.label_helper')),
                // is_default/is_failover are deliberately not editable here — see this
                // resource's own table, "Set as default"/"Set as failover" row actions.
                Toggle::make('is_available')
                    ->label(__('ai_model_options.is_available'))
                    ->helperText(__('ai_model_options.is_available_helper'))
                    ->default(true),
            ]);
    }
}
