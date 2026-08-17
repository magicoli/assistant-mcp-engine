<?php

namespace Magicoli\AssistantMcpEngine\Filament\Resources\Assistants\Pages;

use Magicoli\AssistantMcpEngine\Filament\Resources\Assistants\AssistantResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewAssistant extends ViewRecord
{
    protected static string $resource = AssistantResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
        ];
    }
}
