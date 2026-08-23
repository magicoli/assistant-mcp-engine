<?php

namespace Magicoli\AssistantMcpEngine\Filament\Resources\AiModelOptions;

use Magicoli\AssistantMcpEngine\Filament\Resources\AiModelOptions\Pages\CreateAiModelOption;
use Magicoli\AssistantMcpEngine\Filament\Resources\AiModelOptions\Pages\EditAiModelOption;
use Magicoli\AssistantMcpEngine\Filament\Resources\AiModelOptions\Pages\ListAiModelOptions;
use Magicoli\AssistantMcpEngine\Filament\Resources\AiModelOptions\Schemas\AiModelOptionForm;
use Magicoli\AssistantMcpEngine\Filament\Resources\AiModelOptions\Tables\AiModelOptionsTable;
use Magicoli\AssistantMcpEngine\Models\AssistantAiModelOption;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

/**
 * Global (not tenant-scoped): the list of provider/model pairs an admin curates is shared
 * across every assistant/user — see AssistantAiModelOption's own docblock.
 */
class AiModelOptionResource extends Resource
{
    protected static ?string $model = AssistantAiModelOption::class;

    protected static string|BackedEnum|null $navigationIcon = 'ri-cpu-line';

    public static function getModelLabel(): string
    {
        return __('ai_model_options.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('ai_model_options.plural_label');
    }

    public static function form(Schema $schema): Schema
    {
        return AiModelOptionForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return AiModelOptionsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAiModelOptions::route('/'),
            'create' => CreateAiModelOption::route('/create'),
            'edit' => EditAiModelOption::route('/{record}/edit'),
        ];
    }
}
