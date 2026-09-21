<?php

namespace Magicoli\AssistantMcpEngine\Filament\Concerns;

use Filament\Notifications\Notification;

/**
 * Shared by CreateMailAccount/EditMailAccount and, for the SMTP half, ApplicationSettings: the form's
 * "Test IMAP"/"Test SMTP" actions (see MailAccountForm) write their result into these Livewire
 * component properties, and the page's primary action stays disabled until what it needs has passed.
 * They live on the component because MailAccountForm is a static schema builder with no state; the
 * actions reach it through Filament's `$livewire` injection.
 */
trait HasMailAccountVerification
{
    public bool $imapVerified = false;

    public bool $smtpVerified = false;

    /** @var array<int, string> */
    public array $discoveredFolders = [];

    public function bothVerified(): bool
    {
        return $this->imapVerified && $this->smtpVerified;
    }

    /**
     * The server-side enforcement: disabled() on the primary action only disables the button. Called from
     * beforeCreate()/beforeSave(), halt() aborts the save (leaving the form open) unless the checks passed.
     */
    protected function guardMailAccountVerified(): void
    {
        if ($this->bothVerified()) {
            return;
        }

        Notification::make()
            ->danger()
            ->title(__('mail_accounts.verify_before_save'))
            ->send();

        $this->halt();
    }
}
