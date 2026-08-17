<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\Memories\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Memories\MemoryResource;

class ListMemories extends ListRecords
{
    protected static string $resource = MemoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
