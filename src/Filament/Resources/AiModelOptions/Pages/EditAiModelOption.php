<?php

namespace Magicoli\AssistantMcpEngine\Filament\Resources\AiModelOptions\Pages;

use Magicoli\AssistantMcpEngine\Filament\Resources\AiModelOptions\AiModelOptionResource;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditAiModelOption extends EditRecord
{
    protected static string $resource = AiModelOptionResource::class;

    // House convention: Save lives up here with the other actions, last (the emphasized
    // position) with Delete first — never left at the bottom, where a long form buries it while
    // Delete stays in view. See two-way-ticket's EditTicket for the reference implementation.
    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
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
