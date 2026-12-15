<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\MailAccounts\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\MailAccounts\MailAccountResource;

class ListMailAccounts extends ListRecords
{
    protected static string $resource = MailAccountResource::class;

    /**
     * Skips the list when there is nothing to choose between: no account goes straight to creating the
     * first one, exactly one straight to it.
     */
    public function mount(): void
    {
        parent::mount();

        $accounts = MailAccountResource::getEloquentQuery()->pluck('id');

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
