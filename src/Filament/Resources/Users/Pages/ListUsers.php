<?php

namespace Magicoli\AssistantMcpEngine\Filament\Resources\Users\Pages;

use Magicoli\AssistantMcpEngine\Filament\Resources\Users\UserResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
