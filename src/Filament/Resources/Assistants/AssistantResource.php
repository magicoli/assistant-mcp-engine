<?php

namespace Magicoli\AssistantMcpEngine\Filament\Resources\Assistants;

use Magicoli\AssistantMcpEngine\Filament\Resources\Assistants\Pages\CreateAssistant;
use Magicoli\AssistantMcpEngine\Filament\Resources\Assistants\Pages\EditAssistant;
use Magicoli\AssistantMcpEngine\Filament\Resources\Assistants\Pages\ListAssistants;
use Magicoli\AssistantMcpEngine\Filament\Resources\Assistants\Pages\ViewAssistant;
use Magicoli\AssistantMcpEngine\Filament\Resources\Assistants\Schemas\AssistantForm;
use Magicoli\AssistantMcpEngine\Filament\Resources\Assistants\Schemas\AssistantInfolist;
use Magicoli\AssistantMcpEngine\Filament\Resources\Assistants\Tables\AssistantsTable;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

class AssistantResource extends Resource
{
    protected static ?string $model = Assistant::class;

    protected static string|BackedEnum|null $navigationIcon = 'ri-ai-agent-line';

    public static function getModelLabel(): string
    {
        return __('assistants.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('assistants.plural_label');
    }

    public static function form(Schema $schema): Schema
    {
        return AssistantForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return AssistantInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return AssistantsTable::configure($table);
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
            'index' => ListAssistants::route('/'),
            'create' => CreateAssistant::route('/create'),
            'view' => ViewAssistant::route('/{record}'),
            'edit' => EditAssistant::route('/{record}/edit'),
        ];
    }
}
