<?php

namespace Magicoli\AssistantMcpEngine\Filament\Resources\AiModelOptions\Pages;

use Magicoli\AssistantMcpEngine\Filament\Resources\AiModelOptions\AiModelOptionResource;
use Filament\Resources\Pages\CreateRecord;

class CreateAiModelOption extends CreateRecord
{
    protected static string $resource = AiModelOptionResource::class;

    // Default CreateRecord behaviour redirects to the new row's own edit page — this list is
    // short and admin-curated, so landing back on it (to immediately set default/failover, or
    // add another) is more useful than a lone edit form.
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
