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

        // Unlike Create, this account already has stored credentials that worked the last time
        // they were saved — start verified, and let the form's own afterStateUpdated() hooks
        // (see MailAccountForm) flip either flag back to false the moment someone actually
        // touches an IMAP/SMTP field, so only a real, unverified change blocks Save.
        $this->imapVerified = true;
        $this->smtpVerified = true;

        $this->refreshImapFolders();
    }

    /**
     * discoveredFolders lives on this Livewire component, not the database — it starts
     * empty on every fresh page load, leaving a saved templates_folder/drafts_folder/
     * sent_folder value with nothing to validate its Select option against ("The
     * selected ... folder is invalid"). Re-fetching here fixes that and doubles as an
     * opportunistic re-check that the stored credentials still actually work — if they
     * don't anymore, imapVerified goes back to false exactly as a failed manual "Test
     * IMAP" would, and Save stays blocked until it's re-verified for real.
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

    // House convention: Save lives up here with the other actions, last (the emphasized
    // position), Delete first — never left at the bottom, where a long form buries it. See
    // AssistantResource's EditAssistant / two-way-ticket's EditTicket.
    //
    // "Add another mailbox" only exists on this page (not the usual header CreateAction on a
    // List page) because ListMailAccounts::mount() redirects straight past the list to here
    // the moment there's exactly one account — so this is the only place left to reach Create
    // without going through the URL by hand.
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
     * EditRecord fills the form from $record->attributesToArray(), which applies casts —
     * for the 'encrypted' imap_password/smtp_password (getter returns the real plaintext) that
     * means the actual credentials would otherwise be serialized into the page's Livewire wire
     * payload on every edit-page load. dehydrated() on the form fields only stops them being
     * SAVED back; this stops them being LOADED in, in the first place.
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
