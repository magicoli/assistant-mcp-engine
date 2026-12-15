<?php

namespace Magicoli\AssistantMcpEngine\Mcp\Concerns;

use DirectoryTree\ImapEngine\FolderInterface;
use DirectoryTree\ImapEngine\MessageInterface;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\MailAccounts\Schemas\MailAccountForm;
use Magicoli\AssistantMcpEngine\Models\AssistantMailAccount;

/**
 * Drafts an assistant saves carry a header only that assistant can produce, so it may later delete
 * its own drafts and nothing else.
 */
trait OwnsMailDrafts
{
    protected const DRAFT_OWNER_HEADER = 'X-Assistant-Draft';

    /** Opaque: says which assistant saved the draft without naming it. */
    protected function draftOwnerToken(): ?string
    {
        return $this->assistant ? substr(hash_hmac('sha256', "mail-draft:{$this->assistant->getKey()}", (string) config('app.key')), 0, 32) : null;
    }

    protected function isOwnDraft(MessageInterface $message): bool
    {
        $token = $this->draftOwnerToken();

        return $token !== null && hash_equals($token, trim((string) $message->header(self::DRAFT_OWNER_HEADER)?->getValue()));
    }

    /**
     * The folder given, else the account's drafts folder, else the one the account form would
     * pick (\Drafts flag, then a name with "draft").
     */
    protected function draftsFolder(AssistantMailAccount $account, string $name = ''): ?FolderInterface
    {
        $folders = $account->mailbox()->folders()->get();
        $path = $name !== '' ? $name : ($account->drafts_folder ?: (MailAccountForm::selectStandardFolders(
            $folders->map(fn (FolderInterface $folder): array => ['path' => $folder->path(), 'flags' => $folder->flags()]),
            [],
        )['drafts_folder'] ?? null));

        return $path ? $folders->first(fn (FolderInterface $folder): bool => $folder->path() === $path) : null;
    }
}
