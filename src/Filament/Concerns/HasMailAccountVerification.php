<?php

namespace Magicoli\AssistantMcpEngine\Filament\Concerns;

use Filament\Notifications\Notification;

/**
 * Shared by CreateMailAccount/EditMailAccount and, for the SMTP half only, by
 * ApplicationSettings: the form's own "Test IMAP"/"Test SMTP" actions (see
 * MailAccountForm) write into these component properties on success, and the page's own
 * primary action reads them to stay disabled until what it actually has verification
 * for has passed — see each page's getFormActions()/getHeaderActions().
 *
 * A schema-builder class (MailAccountForm) is static and holds no state of its own; these
 * properties have to live on the Livewire component the schema is rendered inside instead — the
 * form's verify actions reach it via Filament's own `$livewire` closure injection.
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
     * disabled() on the primary action only hides/disables the rendered button — a real UX
     * guard for someone clicking through the form, not a server-side one. Called from
     * beforeCreate()/beforeSave(), this is the actual enforcement: halt() aborts the save
     * (Filament's own mechanism for "stop, but leave the form open") if either check hasn't
     * genuinely passed, regardless of how the request got here.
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
