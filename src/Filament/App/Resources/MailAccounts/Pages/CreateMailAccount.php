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

    // Both start false: a new account has nothing to be verified against. disabled() is the UX guard,
    // beforeCreate() the real one (HasMailAccountVerification::guardMailAccountVerified()).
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
     * create(another: true) resets the form fields but not $imapVerified, $smtpVerified and
     * $discoveredFolders, which live on this page component: they are reset here so the next blank form
     * does not inherit the previous account's verified status.
     */
    public function createAnother(): void
    {
        parent::createAnother();

        $this->imapVerified = false;
        $this->smtpVerified = false;
        $this->discoveredFolders = [];
    }
}
