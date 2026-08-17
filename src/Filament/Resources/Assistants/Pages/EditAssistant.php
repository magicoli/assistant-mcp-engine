<?php

namespace Magicoli\AssistantMcpEngine\Filament\Resources\Assistants\Pages;

use Magicoli\AssistantMcpEngine\Filament\Resources\Assistants\AssistantResource;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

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
}
