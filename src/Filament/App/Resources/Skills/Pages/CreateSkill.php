<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\Skills\Pages;

use Filament\Resources\Pages\CreateRecord;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Skills\Schemas\SkillForm;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Skills\SkillResource;

class CreateSkill extends CreateRecord
{
    protected static string $resource = SkillResource::class;

    /**
     * The real enforcement behind the owner_type Radio's own ->visible() UX guard (see
     * SkillForm) — re-derives owner_user_id/owner_assistant_id server-side rather than
     * trusting owner_type as submitted, so a crafted request can't create an
     * assistant-owned skill without genuinely administering the tenant.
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
