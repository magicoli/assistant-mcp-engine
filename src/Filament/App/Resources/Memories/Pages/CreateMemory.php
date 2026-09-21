<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\Memories\Pages;

use Filament\Resources\Pages\CreateRecord;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Memories\MemoryResource;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Memories\Schemas\MemoryForm;

class CreateMemory extends CreateRecord
{
    protected static string $resource = MemoryResource::class;

    /**
     * The server-side enforcement behind the owner_type Radio's ->visible() guard (see MemoryForm):
     * re-derives owner_user_id/owner_assistant_id instead of trusting owner_type, so a crafted request
     * cannot create an assistant-owned memory without administering the tenant.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        [$data['owner_user_id'], $data['owner_assistant_id']] = MemoryForm::resolveOwnerIdsFromData($data);
        unset($data['owner_type']);

        return $data;
    }
}
