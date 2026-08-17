<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\Skills\Pages;

use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Skills\SkillResource;

class ViewSkill extends ViewRecord
{
    protected static string $resource = SkillResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
        ];
    }
}
