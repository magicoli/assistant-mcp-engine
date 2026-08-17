<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\MailAccounts\Pages;

use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\MailAccounts\MailAccountResource;
use Magicoli\AssistantMcpEngine\Filament\Concerns\HasMailAccountVerification;

class CreateMailAccount extends CreateRecord
{
    use HasMailAccountVerification;

    protected static string $resource = MailAccountResource::class;

    // Both start false (the trait's own default): a brand new account has nothing to be
    // verified against yet, so nothing survives to prove the IMAP/SMTP fields it's about to
    // save actually work. disabled() below is the UX guard (the button itself); beforeCreate()
    // is the real one — see HasMailAccountVerification::guardMailAccountVerified().
    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()
            ->disabled(fn (): bool => ! $this->bothVerified())
            ->tooltip(fn (): ?string => $this->bothVerified() ? null : __('mail_accounts.verify_before_save'));
    }

    protected function beforeCreate(): void
    {
        $this->guardMailAccountVerified();
    }

    /**
     * create(another: true) (Filament\Resources\Pages\CreateRecord) resets the form's own
     * fields via fillForm() but has no idea $imapVerified/$smtpVerified/$discoveredFolders
     * exist — those live on this page component (see HasMailAccountVerification), entirely
     * outside $this->form's state, so they silently carried the PREVIOUS account's verified
     * status into the next, blank form. Confirmed live: "✓ Vérifié" showing on a form with no
     * password even typed yet, staying that way until any IMAP field's own afterStateUpdated()
     * happened to flip it off as a side effect.
     */
    public function createAnother(): void
    {
        parent::createAnother();

        $this->imapVerified = false;
        $this->smtpVerified = false;
        $this->discoveredFolders = [];
    }
}
