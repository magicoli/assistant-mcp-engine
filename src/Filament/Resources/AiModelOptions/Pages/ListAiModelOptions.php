<?php

namespace Magicoli\AssistantMcpEngine\Filament\Resources\AiModelOptions\Pages;

use Magicoli\AssistantMcpEngine\Filament\Resources\AiModelOptions\AiModelOptionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListAiModelOptions extends ListRecords
{
    protected static string $resource = AiModelOptionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
