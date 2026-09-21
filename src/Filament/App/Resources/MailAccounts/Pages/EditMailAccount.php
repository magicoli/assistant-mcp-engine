<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\MailAccounts\Pages;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\MailAccounts\MailAccountResource;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\MailAccounts\Schemas\MailAccountForm;
use Magicoli\AssistantMcpEngine\Filament\Concerns\HasMailAccountVerification;
use Throwable;

class EditMailAccount extends EditRecord
{
    use HasMailAccountVerification;

    protected static string $resource = MailAccountResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        // The stored credentials worked when they were saved: start verified. The afterStateUpdated() hooks of
        // MailAccountForm reset a flag when an IMAP/SMTP field is touched, so only a real, unverified change
        // blocks Save.
        $this->imapVerified = true;
        $this->smtpVerified = true;

        $this->refreshImapFolders();
    }

    /**
     * discoveredFolders lives on this component, not in the database: it starts empty on each load and
     * the saved folders would fail validation ("The selected ... folder is invalid"). Re-fetching it also
     * re-checks the stored credentials: if they no longer work, imapVerified goes back to false.
     */
    protected function refreshImapFolders(): void
    {
        try {
            $folders = MailAccountForm::fetchImapFolders($this->record->mailbox());
            $this->discoveredFolders = collect($folders)->pluck('path')->all();
        } catch (Throwable) {
            $this->imapVerified = false;
        }
    }

    // Save sits with the other actions, last (the emphasized position), Delete first, like
    // AssistantResource's EditAssistant and two-way-ticket's EditTicket. "Add another mailbox" lives here
    // because ListMailAccounts::mount() skips the list when there is exactly one account.
    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
            Action::make('addAnother')
                ->label(__('mail_accounts.add_another'))
                ->icon('ri-mail-add-line')
                ->color('gray')
                ->url(fn (): string => MailAccountResource::getUrl('create')),
            Action::make('save')
                ->label(__('common.save'))
                ->action('save')
                ->keyBindings(['mod+s'])
                ->disabled(fn (): bool => ! $this->bothVerified())
                ->tooltip(fn (): ?string => $this->bothVerified() ? null : __('mail_accounts.verify_before_save')),
        ];
    }

    protected function getFormActions(): array
    {
        return [];
    }

    // disabled() above is the UX guard (the button itself); this is the real one — see
    // HasMailAccountVerification::guardMailAccountVerified().
    protected function beforeSave(): void
    {
        $this->guardMailAccountVerified();
    }

    /**
     * EditRecord fills the form from attributesToArray(), which applies casts: the 'encrypted'
     * imap_password/smtp_password would put the plaintext credentials in the Livewire payload of every
     * edit page. They are dropped here so they are never loaded; dehydrated() on the fields only stops
     * them being saved back.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        unset($data['imap_password'], $data['smtp_password']);

        return $data;
    }
}
