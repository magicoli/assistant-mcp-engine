<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\MailAccounts\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\MailAccounts\MailAccountResource;

class ListMailAccounts extends ListRecords
{
    protected static string $resource = MailAccountResource::class;

    /**
     * A list only means something once there's something to choose between. Nothing to
     * configure yet — go straight to creating the first one; exactly one — go straight to it,
     * skipping a list of one row nobody needs to see. Two or more is the only case this page
     * itself actually has to render.
     */
    public function mount(): void
    {
        parent::mount();

        $accounts = auth()->user()->mailAccounts()->pluck('id');

        if ($accounts->isEmpty()) {
            $this->redirect(MailAccountResource::getUrl('create'));

            return;
        }

        if ($accounts->count() === 1) {
            $this->redirect(MailAccountResource::getUrl('edit', ['record' => $accounts->first()]));
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
