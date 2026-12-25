<?php

namespace Magicoli\AssistantMcpEngine\Filament\Resources\McpTools\Pages;

use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Magicoli\AssistantMcpEngine\Filament\Resources\McpTools\McpToolResource;

class EditMcpTool extends EditRecord
{
    protected static string $resource = McpToolResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('save')
                ->label(__('common.save'))
                ->action('save')
                ->keyBindings(['mod+s']),
        ];
    }

    protected function getFormActions(): array
    {
        return [];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
