<?php

namespace Magicoli\AssistantMcpEngine\Filament\Resources\McpTools;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Magicoli\AssistantMcpEngine\Filament\Resources\McpTools\Pages\EditMcpTool;
use Magicoli\AssistantMcpEngine\Filament\Resources\McpTools\Pages\ListMcpTools;
use Magicoli\AssistantMcpEngine\Filament\Resources\McpTools\Schemas\McpToolForm;
use Magicoli\AssistantMcpEngine\Filament\Resources\McpTools\Tables\McpToolsTable;
use Magicoli\AssistantMcpEngine\Models\McpTool;

/**
 * Global: the tools of the MCP servers, the same for every user. Rows come from the seed and from
 * `assistant:mcp-tools`; here an administrator sets their family and whether everyone gets them.
 */
class McpToolResource extends Resource
{
    protected static ?string $model = McpTool::class;

    protected static string|BackedEnum|null $navigationIcon = 'ri-tools-line';

    public static function getModelLabel(): string
    {
        return __('mcp_tools.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('mcp_tools.plural_label');
    }

    public static function form(Schema $schema): Schema
    {
        return McpToolForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return McpToolsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMcpTools::route('/'),
            'edit' => EditMcpTool::route('/{record}/edit'),
        ];
    }
}
