<?php

namespace Magicoli\AssistantMcpEngine\Models;

use DirectoryTree\ImapEngine\FolderInterface;
use DirectoryTree\ImapEngine\Laravel\ImapManager;
use DirectoryTree\ImapEngine\Mailbox;
use DirectoryTree\ImapEngine\MailboxInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use InvalidArgumentException;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Database\Factories\AssistantMailAccountFactory;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\MailAccounts\Schemas\MailAccountForm;
use Throwable;

class AssistantMailAccount extends Model
{
    /** @use HasFactory<AssistantMailAccountFactory> */
    use HasFactory;

    protected $fillable = ['user_id', 'label', 'type', 'context', 'from_name', 'from_address',
        'imap_host', 'imap_port', 'imap_encryption', 'imap_username', 'imap_password',
        'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_username', 'smtp_password',
        'signature', 'templates_folder', 'drafts_folder', 'sent_folder', 'always_bcc'];

    protected $hidden = ['imap_password', 'smtp_password'];

    protected static function newFactory(): AssistantMailAccountFactory
    {
        return AssistantMailAccountFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'imap_password' => 'encrypted',
            'smtp_password' => 'encrypted',
        ];
    }

    protected static function booted(): void
    {
        // Same pattern as Assistant::owner_id — the form never shows user_id at all, a person
        // only ever manages their own accounts (see MailAccountResource::getEloquentQuery()).
        static::creating(function (AssistantMailAccount $account): void {
            $account->user_id ??= auth()->id();
        });
    }

    /** config('auth.providers.users.model'): the engine doesn't own the app's own User model. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(config('auth.providers.users.model'));
    }

    /** The assistants this account is shared with; no other assistant can reach it. */
    public function assistants(): BelongsToMany
    {
        return $this->belongsToMany(Assistant::class)->withTimestamps();
    }

    /**
     * The accounts a conversation between this user and this assistant may use: the
     * user's own accounts shared with that assistant. None without an assistant.
     *
     * @return Builder<AssistantMailAccount>
     */
    public static function forContext(?AssistantUser $user, ?Assistant $assistant): Builder
    {
        if (! $user || ! $assistant) {
            return static::query()->whereRaw('1 = 0');
        }

        return static::query()
            ->where('user_id', $user->getKey())
            ->whereHas('assistants', fn (Builder $query) => $query->whereKey($assistant->getKey()));
    }

    /** Per-account, not per-user: ImapManager's cache is keyed by this across the app. */
    public function connectionName(): string
    {
        return "mail-account-{$this->getKey()}";
    }

    /**
     * mailbox($name) first, not register(): register() rebuilds and overwrites ImapManager's cache entry,
     * which would clobber a test's Imap::fake($name, ...). mailbox() checks that cache first and only
     * throws when nothing is registered, then the real connection is built. A kept connection the
     * server no longer answers on is replaced, so a long-running worker never reuses a dead one.
     */
    public function mailbox(): MailboxInterface
    {
        $manager = app(ImapManager::class);

        try {
            $mailbox = $manager->mailbox($this->connectionName());
        } catch (InvalidArgumentException) {
            return $manager->register($this->connectionName(), $this->imapConfig())
                ->mailbox($this->connectionName());
        }

        if ($mailbox instanceof Mailbox && $mailbox->connected() && ! $this->answers($mailbox)) {
            $mailbox->disconnect();

            return $manager->register($this->connectionName(), $this->imapConfig())
                ->mailbox($this->connectionName());
        }

        return $mailbox;
    }

    /** Whether the server still answers on a kept connection: it drops idle sessions on its own. */
    private function answers(Mailbox $mailbox): bool
    {
        try {
            $mailbox->connection()->noop();

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * The folder named, else the one set for this field (drafts_folder, sent_folder), else the one
     * the server flags for that use (RFC 6154 \Drafts, \Sent), else one whose name says so.
     */
    public function standardFolder(string $field, string $name = ''): ?FolderInterface
    {
        $folders = $this->mailbox()->folders()->get();
        $path = $name !== '' ? $name : ($this->{$field} ?: (MailAccountForm::selectStandardFolders(
            $folders->map(fn (FolderInterface $folder): array => ['path' => $folder->path(), 'flags' => $folder->flags()]),
            [],
        )[$field] ?? null));

        return $path ? $folders->first(fn (FolderInterface $folder): bool => $folder->path() === $path) : null;
    }

    /**
     * The addresses every mail of this account goes to in bcc, lowercased.
     *
     * @return array<int, string>
     */
    public function alwaysBcc(): array
    {
        return array_values(array_filter(array_map(fn (string $address): string => strtolower(trim($address)), explode(',', (string) $this->always_bcc))));
    }

    /**
     * @return array<string, mixed>
     */
    public function imapConfig(): array
    {
        return [
            'host' => $this->imap_host,
            'port' => $this->imap_port,
            'username' => $this->imap_username,
            'password' => $this->imap_password,
            'encryption' => $this->imap_encryption,
        ];
    }

    /**
     * Pins the SMTP scheme explicitly: Laravel's Mail::build() would infer it from the port (465 =>
     * smtps).
     *
     * @return array<string, mixed>
     */
    public function smtpConfig(): array
    {
        return [
            'transport' => 'smtp',
            'scheme' => $this->smtp_encryption === 'ssl' ? 'smtps' : 'smtp',
            'host' => $this->smtp_host,
            'port' => $this->smtp_port,
            'username' => $this->smtp_username,
            'password' => $this->smtp_password,
        ];
    }
}
