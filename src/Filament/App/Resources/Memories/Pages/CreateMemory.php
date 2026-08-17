<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\Memories\Pages;

use Filament\Resources\Pages\CreateRecord;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Memories\MemoryResource;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Memories\Schemas\MemoryForm;

class CreateMemory extends CreateRecord
{
    protected static string $resource = MemoryResource::class;

    /**
     * The real enforcement behind the owner_type Radio's own ->visible() UX guard (see
     * MemoryForm) — re-derives owner_user_id/owner_assistant_id server-side rather than
     * trusting owner_type as submitted, so a crafted request can't create an
     * assistant-owned memory without genuinely administering the tenant.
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
