<?php

namespace Magicoli\AssistantMcpEngine\Filament\Resources\Assistants\Pages;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Magicoli\AssistantMcpEngine\Filament\Resources\Assistants\AssistantResource;

class EditAssistant extends EditRecord
{
    protected static string $resource = AssistantResource::class;

    // House convention: Save lives up here with the other actions, last (the emphasized
    // position) with Delete first — never left at the bottom, where a long form buries it while
    // Delete stays in view. See two-way-ticket's EditTicket for the reference implementation.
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
     * The form holds some options only: the others (Talk, the Models table) stay as they are.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (array_key_exists('options', $data)) {
            $data['options'] = array_replace_recursive($this->record->options ?? [], $data['options'] ?? []);
        }

        return $data;
    }
}
