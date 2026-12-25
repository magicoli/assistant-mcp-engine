<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\Roles\Pages;

use Filament\Resources\Pages\CreateRecord;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Roles\RoleResource;

class CreateRole extends CreateRecord
{
    use RoleTools;

    protected static string $resource = RoleResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['owner_user_id'] = auth()->id();

        return $data;
    }

    protected function afterCreate(): void
    {
        $this->saveToolLists($this->record);
    }
}
