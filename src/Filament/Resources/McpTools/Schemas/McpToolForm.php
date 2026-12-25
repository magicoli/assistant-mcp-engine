<?php

namespace Magicoli\AssistantMcpEngine\Filament\Resources\McpTools\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Magicoli\AssistantMcpEngine\Models\McpTool;

class McpToolForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('server')
                    ->label(__('mcp_tools.server'))
                    ->disabled(),
                TextInput::make('name')
                    ->label(__('mcp_tools.name'))
                    ->disabled(),
                Select::make('family')
                    ->label(__('mcp_tools.family'))
                    ->options(fn (): array => McpTool::families())
                    ->placeholder(McpTool::familyLabel(null)),
                Toggle::make('always')
                    ->label(__('mcp_tools.always'))
                    ->helperText(__('mcp_tools.always_helper')),
                Toggle::make('for_visitors')
                    ->label(__('mcp_tools.for_visitors'))
                    ->helperText(__('mcp_tools.for_visitors_helper')),
                Textarea::make('description')
                    ->label(__('mcp_tools.description'))
                    ->autosize(),
            ]);
    }
}
