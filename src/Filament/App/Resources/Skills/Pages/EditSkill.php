<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\Skills\Pages;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Skills\Schemas\SkillForm;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Skills\SkillResource;

class EditSkill extends EditRecord
{
    protected static string $resource = SkillResource::class;

    // House convention: Save lives up here with the other actions, last (the emphasized
    // position) with Delete first — never left at the bottom, where a long form buries it
    // while Delete stays in view. See EditAssistant/two-way-ticket's EditTicket.
    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
            ViewAction::make(),
            Action::make('save')
                ->label(__('common.save'))
                ->action('save')
                ->keyBindings(['mod+s']),
        ];
    }

    protected function getFormActions(): array
    {
        return [];
    }

    /**
     * owner_type is a virtual field (see SkillForm) with no column of its own — derived
     * here from whichever of the two real owner columns is actually set, the same
     * "exactly one" invariant AssistantSkill::booted() enforces.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['owner_type'] = filled($data['owner_assistant_id'] ?? null) ? 'assistant' : 'me';

        return $data;
    }

    /**
     * Same real enforcement as CreateSkill::mutateFormDataBeforeCreate() — see its own
     * docblock.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        [$data['owner_user_id'], $data['owner_assistant_id']] = SkillForm::resolveOwnerIdsFromData(
            $data,
            $this->record->owner_assistant_id,
        );
        unset($data['owner_type']);

        return $data;
    }
}
