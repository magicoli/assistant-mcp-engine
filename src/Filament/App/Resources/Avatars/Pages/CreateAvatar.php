<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\Avatars\Pages;

use Filament\Resources\Pages\CreateRecord;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Avatars\AvatarResource;
use Magicoli\AssistantMcpEngine\Models\Assistant;

class CreateAvatar extends CreateRecord
{
    protected static string $resource = AvatarResource::class;

    /**
     * The avatar always belongs to the current Assistant, whatever the request carries.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['assistant_id'] = Assistant::current()->getKey();

        return $data;
    }
}
