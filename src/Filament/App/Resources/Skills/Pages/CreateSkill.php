<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\Skills\Pages;

use Filament\Resources\Pages\CreateRecord;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Skills\Schemas\SkillForm;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Skills\SkillResource;

class CreateSkill extends CreateRecord
{
    protected static string $resource = SkillResource::class;

    /**
     * The server-side enforcement behind the owner_type Radio's ->visible() guard (see SkillForm):
     * re-derives owner_user_id/owner_assistant_id instead of trusting owner_type, so a crafted request
     * cannot create an assistant-owned skill without administering the tenant.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        [$data['owner_user_id'], $data['owner_assistant_id']] = SkillForm::resolveOwnerIdsFromData($data);
        unset($data['owner_type']);

        return $data;
    }
}
