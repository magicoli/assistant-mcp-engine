<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\MailAccounts\Schemas;

use DirectoryTree\ImapEngine\Mailbox;
use DirectoryTree\ImapEngine\MailboxInterface;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Magicoli\AssistantMcpEngine\Models\AssistantMailAccount;
use Magicoli\AssistantMcpEngine\Support\MailAutodiscovery;
use Magicoli\AssistantMcpEngine\Support\MailProviderPresets;
use Throwable;

class MailAccountForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->inlineLabel(true)
            ->components([
                Section::make(__('mail_accounts.identity'))
                    ->aside()
                    ->schema([
                        TextInput::make('from_address')
                            ->label(__('mail_accounts.from_address'))
                            ->email()
                            ->required()
                            ->live(onBlur: true)
                            // Only fills still-empty fields — never overwrites one someone
                            // already typed, on create or on a later edit.
                            ->afterStateUpdated(function (Get $get, Set $set, ?string $state): void {
                                if (blank($get('label'))) {
                                    $set('label', $state);
                                }

                                if (blank($get('imap_username'))) {
                                    $set('imap_username', $state);
                                }

                                if (blank($get('smtp_username'))) {
                                    $set('smtp_username', $state);
                                }

                                static::applyDomainDefaults($get, $set, $state);
                            }),
                        TextInput::make('from_name')
                            ->label(__('mail_accounts.from_name'))
                            ->required(),
                        Select::make('type')
                            ->label(__('mail_accounts.type'))
                            ->options([
                                'default' => __('mail_accounts.type_default'),
                                'work' => __('mail_accounts.type_work'),
                                'personal' => __('mail_accounts.type_personal'),
                                'shared' => __('mail_accounts.type_shared'),
                                'other' => __('mail_accounts.type_other'),
                            ])
                            ->default('default')
                            ->required(),
                        TextInput::make('label')
                            ->label(__('mail_accounts.label_field'))
                            ->placeholder(__('mail_accounts.label_placeholder')),
                        Textarea::make('signature')
                            ->label(__('mail_accounts.signature'))
                            ->autosize(),
                    ]),
                Section::make(__('mail_accounts.context'))
                    ->aside()
                    ->schema([
                        Textarea::make('context')
                            ->hiddenLabel()
                            ->inlineLabel(false)
                            ->autosize()
                            ->helperText(__('mail_accounts.context_helper'))
                            ->placeholder(__('mail_accounts.context_placeholder')),
                    ]),
                static::makeSectionImap($schema),
                static::makeSectionSmtp($schema),
                Section::make(__('mail_accounts.folders'))
                    ->aside()
                    ->schema([
                        // A Section's own ->description() renders next to the (aside) label,
                        // not above the fields — wrong place for text meant to read as part of
                        // the field block itself. This is the same schema tree forms and
                        // infolists both share, so a plain read-only entry works here too.
                        TextEntry::make('folders_description')
                            ->hiddenLabel()
                            ->inlineLabel(false)
                            ->extraAttributes(['class' => 'fi-section-header-description'])
                            ->state(__('mail_accounts.folders_description')),
                        Select::make('templates_folder')
                            ->label(__('mail_accounts.templates_folder'))
                            ->helperText(__('mail_accounts.templates_folder_helper'))
                            ->options(fn ($livewire): array => array_combine($livewire->discoveredFolders, $livewire->discoveredFolders))
                            ->searchable()
                            ->disabled(fn ($livewire): bool => ! $livewire->imapVerified)
                            ->placeholder(fn ($livewire): string => $livewire->imapVerified ? __('mail_accounts.folder_placeholder') : __('mail_accounts.folder_verify_first')),
                        Select::make('drafts_folder')
                            ->label(__('mail_accounts.drafts_folder'))
                            ->helperText(__('mail_accounts.drafts_folder_helper'))
                            ->options(fn ($livewire): array => array_combine($livewire->discoveredFolders, $livewire->discoveredFolders))
                            ->searchable()
                            ->disabled(fn ($livewire): bool => ! $livewire->imapVerified)
                            ->placeholder(fn ($livewire): string => $livewire->imapVerified ? __('mail_accounts.folder_placeholder') : __('mail_accounts.folder_verify_first')),
                        Select::make('sent_folder')
                            ->label(__('mail_accounts.sent_folder'))
                            ->options(fn ($livewire): array => array_combine($livewire->discoveredFolders, $livewire->discoveredFolders))
                            ->searchable()
                            ->disabled(fn ($livewire): bool => ! $livewire->imapVerified)
                            ->placeholder(fn ($livewire): string => $livewire->imapVerified ? __('mail_accounts.folder_placeholder') : __('mail_accounts.folder_verify_first')),
                    ]),
            ]);
    }

    /**
     * Picks templates/drafts/sent from a set of discovered folders, without ever
     * overriding a field that already holds a value. Pure and Filament-free (plain
     * arrays and a Collection in, an array of field => path out) specifically so it can
     * be unit tested without a live or fake IMAP connection — the connection itself is
     * the one part of this form nothing but a real socket can exercise, per this
     * resource's own test suite.
     *
     * The server's own RFC 6154 SPECIAL-USE flags (\Drafts, \Sent) are authoritative
     * where present — trusted first. There's no such flag for "templates" (not a
     * standard special-use attribute), so name-matching is the only signal for that
     * one, and the fallback for whichever of drafts/sent the server didn't flag.
     *
     * @param  Collection<int, array{path: string, flags: string[]}>  $folders
     * @param  array<string, string|null>  $current  current form values, keyed by field name
     * @return array<string, string> only the fields that should be set
     */
    public static function selectStandardFolders(Collection $folders, array $current): array
    {
        $selected = [];

        $isBlank = fn (string $field): bool => blank($current[$field] ?? null) && blank($selected[$field] ?? null);

        foreach (['drafts_folder' => '\Drafts', 'sent_folder' => '\Sent'] as $field => $flag) {
            if (! $isBlank($field)) {
                continue;
            }

            $match = $folders->first(
                fn (array $folder): bool => collect($folder['flags'])
                    ->contains(fn (string $f): bool => strtolower($f) === strtolower($flag))
            );

            if ($match) {
                $selected[$field] = $match['path'];
            }
        }

        foreach ([
            'templates_folder' => 'template',
            'drafts_folder' => 'draft',
            'sent_folder' => 'sent',
        ] as $field => $needle) {
            if (! $isBlank($field)) {
                continue;
            }

            $match = $folders->first(
                fn (array $folder): bool => str_contains(strtolower($folder['path']), $needle)
            );

            if ($match) {
                $selected[$field] = $match['path'];
            }
        }

        return $selected;
    }

    /**
     * Only touches host/port/encryption while the relevant host field is still blank —
     * the moment either one holds a value (preset-filled a keystroke ago, or typed by
     * hand), this stops overwriting anything. IMAP and SMTP are gated independently so
     * customizing one side doesn't block auto-fill on the other.
     *
     * Three layers, cheapest first: MailProviderPresets' static table (instant, a
     * handful of majors), then MailAutodiscovery's real per-domain DNS/autoconfig
     * lookup (a genuine network round trip — this is what actually resolves a
     * self-hosted domain correctly, unlike a guess), then the bare
     * imap.{domain}/smtp.{domain} convention as the last resort when neither finds
     * anything.
     */
    private static function applyDomainDefaults(Get $get, Set $set, ?string $email): void
    {
        $parts = explode('@', (string) $email);

        if (count($parts) !== 2 || blank($parts[1])) {
            return;
        }

        $domain = $parts[1];
        $preset = MailProviderPresets::forDomain($domain) ?? app(MailAutodiscovery::class)->forDomain($domain);

        if (blank($get('imap_host'))) {
            $set('imap_host', $preset['imap_host'] ?? "imap.{$domain}");
            $set('imap_port', $preset['imap_port'] ?? 993);
            $set('imap_encryption', $preset['imap_encryption'] ?? 'ssl');
        }

        if (blank($get('smtp_host'))) {
            $set('smtp_host', $preset['smtp_host'] ?? "smtp.{$domain}");
            $set('smtp_port', $preset['smtp_port'] ?? 587);
            $set('smtp_encryption', $preset['smtp_encryption'] ?? 'tls');
        }
    }

    public static function makeSectionImap(Schema $schema): Section
    {
        return Section::make(__('mail_accounts.imap'))
            ->aside()
            ->schema([
                TextInput::make('imap_host')
                    ->label(__('mail_accounts.host'))
                    ->required()
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn ($livewire) => $livewire->imapVerified = false),
                TextInput::make('imap_port')
                    ->label(__('mail_accounts.port'))
                    ->numeric()
                    ->default(993)
                    ->required()
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn ($livewire) => $livewire->imapVerified = false),
                Select::make('imap_encryption')
                    ->label(__('mail_accounts.encryption'))
                    ->options(['ssl' => 'SSL', 'tls' => 'TLS', '' => __('common.none')])
                    ->default('ssl')
                    ->live()
                    ->native(false)
                    ->afterStateUpdated(fn ($livewire) => $livewire->imapVerified = false),
                TextInput::make('imap_username')
                    ->label(__('mail_accounts.username'))
                    ->required()
                    ->live(onBlur: true)
                    ->afterStateUpdated(function ($livewire, Get $get, Set $set, ?string $state): void {
                        $livewire->imapVerified = false;

                        if (blank($get('smtp_username'))) {
                            $set('smtp_username', $state);
                        }
                    }),
                TextInput::make('imap_password')
                    ->label(__('mail_accounts.password'))
                    ->password()
                    ->revealable()
                    ->autocomplete('new-password')
                    ->required(fn (string $operation): bool => $operation === 'create')
                    // Same dehydrated()-on-blank pattern as UserForm's own password
                    // field — but that alone isn't enough here: see EditMailAccount's
                    // mutateFormDataBeforeFill(), which stops the *existing* decrypted
                    // password from ever reaching the form in the first place. UserForm
                    // gets away without that because User::password uses the 'hashed'
                    // cast (the getter returns a bcrypt hash, never the real password) —
                    // AssistantMailAccount's 'encrypted' cast getter returns the real plaintext.
                    ->dehydrated(fn (?string $state): bool => filled($state))
                    ->placeholder(fn (string $operation): ?string => $operation === 'create' ? null : __('mail_accounts.password_placeholder'))
                    ->live(onBlur: true)
                    // Same-account IMAP/SMTP credentials are the common case — copied across
                    // like the host/port/encryption defaults above, only while smtp_password is
                    // still blank. create-only, unlike the username copy just above: on edit, a
                    // blank smtp_password field doesn't mean "no password set" the way a blank
                    // username field would — see this field's own docblock (mutateFormDataBeforeFill
                    // keeps the real, already-stored password out of the form on purpose). Copying
                    // here on edit would silently overwrite a genuinely different, already-saved
                    // SMTP password with whatever IMAP's was just changed to.
                    ->afterStateUpdated(function ($livewire, Get $get, Set $set, ?string $state, string $operation): void {
                        $livewire->imapVerified = false;

                        if ($operation === 'create' && blank($get('smtp_password'))) {
                            $set('smtp_password', $state);
                            $livewire->smtpVerified = false;
                        }
                    }),
                Actions::make([static::testImapAction()]),
            ]);
    }

    private static function testImapAction(): Action
    {
        return Action::make('testImap')
            ->label(fn ($livewire) => $livewire->imapVerified ? __('mail_accounts.verified') : __('mail_accounts.test_connection'))
            ->icon(fn ($livewire) => $livewire->imapVerified ? 'ri-checkbox-circle-fill' : null)
            ->color(fn ($livewire) => $livewire->imapVerified ? 'success' : 'gray')
            ->action(function (Get $get, Set $set, $livewire, ?AssistantMailAccount $record): void {
                $password = filled($get('imap_password')) ? $get('imap_password') : $record?->imap_password;

                try {
                    $mailbox = Mailbox::make([
                        'host' => $get('imap_host'),
                        'port' => (int) $get('imap_port'),
                        'username' => $get('imap_username'),
                        'password' => $password,
                        'encryption' => $get('imap_encryption'),
                    ]);
                    $rawFolders = collect(static::fetchImapFolders($mailbox));

                    $livewire->imapVerified = true;
                    $livewire->discoveredFolders = $rawFolders->pluck('path')->all();

                    $current = [
                        'templates_folder' => $get('templates_folder'),
                        'drafts_folder' => $get('drafts_folder'),
                        'sent_folder' => $get('sent_folder'),
                    ];

                    foreach (static::selectStandardFolders($rawFolders, $current) as $field => $value) {
                        $set($field, $value);
                    }

                    Notification::make()
                        ->success()
                        ->title(__('mail_accounts.connection_ok'))
                        ->send();
                } catch (Throwable $e) {
                    $livewire->imapVerified = false;

                    Notification::make()
                        ->danger()
                        ->title(__('mail_accounts.connection_failed'))
                        ->body($e->getMessage())
                        ->send();
                }
            });
    }

    /**
     * Connects and lists real folders — the core of "Test IMAP", also called from
     * EditMailAccount::mount() to repopulate discoveredFolders on every page load (it
     * lives on the Livewire component, not the database, so it starts empty on a fresh
     * load — leaving a saved templates_folder/drafts_folder/sent_folder with nothing to
     * validate against, hence "The selected ... folder is invalid") and, as a side
     * effect, to opportunistically re-check the stored credentials still actually work.
     *
     * Takes an already-built mailbox rather than raw config, so each caller supplies
     * whichever connection its own context needs: a fresh Mailbox::make() straight from
     * live, possibly-unsaved form values for the Action; the account's own registered
     * mailbox() — real or, in tests, faked via Imap::fake() — for mount()'s re-check of
     * what's already stored, which Mailbox::make() has no way to satisfy since it always
     * opens a brand new, unfakeable connection.
     *
     * Throws on failure rather than swallowing it — each caller decides what a failed
     * connection means for it (the Action shows the exception message; mount() just
     * flips imapVerified back off).
     *
     * @return array<int, array{path: string, flags: string[]}>
     */
    public static function fetchImapFolders(MailboxInterface $mailbox): array
    {
        $mailbox->connect();

        return $mailbox->folders()->get()->map(fn ($folder): array => [
            'path' => $folder->path(),
            'flags' => $folder->flags(),
        ])->all();
    }

    /**
     * $required is false for ApplicationSettings: a blank app-wide SMTP override is a
     * valid, expected state (falls through to config('mail.*')), unlike an AssistantMailAccount
     * with no working SMTP, which is useless — so the fields themselves stay optional
     * there. The verify-before-save gate is a separate, unrelated concern:
     * ApplicationSettings has no such gate wired at all right now (see its own
     * class docblock), only the "Test SMTP" button this section already carries.
     *
     * Same flag also gates the config('mail.mailers.smtp.*') placeholders: a
     * AssistantMailAccount has no config-level fallback to name, blank there just means "not
     * filled in yet", not "will use this other value instead".
     */
    public static function makeSectionSmtp(Schema $schema, bool $required = true): Section
    {
        return Section::make(__('mail_accounts.smtp'))
            ->aside()
            ->schema([
                TextInput::make('smtp_host')
                    ->label(__('mail_accounts.host'))
                    ->required($required)
                    ->placeholder($required ? null : static::placeholderConfigDefault(config('mail.mailers.smtp.host')))
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn ($livewire) => $livewire->smtpVerified = false),
                TextInput::make('smtp_port')
                    ->label(__('mail_accounts.port'))
                    ->numeric()
                    ->default(587)
                    ->required($required)
                    ->placeholder($required ? null : static::placeholderConfigDefault(config('mail.mailers.smtp.port')))
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn ($livewire) => $livewire->smtpVerified = false),
                Select::make('smtp_encryption')
                    ->label(__('mail_accounts.encryption'))
                    ->options(['tls' => 'TLS', 'ssl' => 'SSL', '' => __('common.none')])
                    ->default('tls')
                    ->live()
                    ->native(false)
                    // config('mail.mailers.smtp.scheme') isn't guaranteed to already be
                    // one of this Select's own ssl/tls/none values (Laravel infers the
                    // real scheme from the port when it's blank, which is the common
                    // case) — shown as whatever's actually configured rather than
                    // reimplementing that inference just for a hint.
                    ->placeholder($required ? null : static::placeholderConfigDefault(config('mail.mailers.smtp.scheme') ?: __('common.none')))
                    ->afterStateUpdated(fn ($livewire) => $livewire->smtpVerified = false),
                TextInput::make('smtp_username')
                    ->label(__('mail_accounts.username'))
                    ->required($required)
                    ->placeholder($required ? null : static::placeholderConfigDefault(config('mail.mailers.smtp.username') ?: __('common.none')))
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn ($livewire) => $livewire->smtpVerified = false),
                TextInput::make('smtp_password')
                    ->label(__('mail_accounts.password'))
                    ->password()
                    ->revealable()
                    ->autocomplete('new-password')
                    ->required(fn (string $operation): bool => $required && $operation === 'create')
                    ->dehydrated(fn (?string $state): bool => filled($state))
                    // Never the actual config default here, unlike every other field
                    // above — a password placeholder renders as plain visible text, not
                    // masked, so echoing the real secret back would leak it.
                    ->placeholder(fn (string $operation): ?string => match (true) {
                        $operation === 'create' => null,
                        ! $required => __('settings.use_config_default_hidden'),
                        default => __('mail_accounts.password_placeholder'),
                    })
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn ($livewire) => $livewire->smtpVerified = false),
                Actions::make([static::testSmtpAction()]),
            ]);
    }

    private static function testSmtpAction(): Action
    {
        return Action::make('testSmtp')
            ->label(fn ($livewire) => $livewire->smtpVerified ? __('mail_accounts.verified') : __('mail_accounts.test_connection'))
            ->icon(fn ($livewire) => $livewire->smtpVerified ? 'ri-checkbox-circle-fill' : null)
            ->color(fn ($livewire) => $livewire->smtpVerified ? 'success' : 'gray')
            ->action(function (Get $get, $livewire, ?AssistantMailAccount $record): void {
                $password = filled($get('smtp_password')) ? $get('smtp_password') : $record?->smtp_password;

                try {
                    $transport = Mail::build([
                        'transport' => 'smtp',
                        'scheme' => $get('smtp_encryption') === 'ssl' ? 'smtps' : 'smtp',
                        'host' => $get('smtp_host'),
                        'port' => (int) $get('smtp_port'),
                        'username' => $get('smtp_username'),
                        'password' => $password,
                    ])->getSymfonyTransport();

                    // start(): connects and authenticates without sending a message —
                    // the SMTP equivalent of Mailbox::connect().
                    $transport->start();

                    $livewire->smtpVerified = true;

                    Notification::make()
                        ->success()
                        ->title(__('mail_accounts.connection_ok'))
                        ->send();
                } catch (Throwable $e) {
                    $livewire->smtpVerified = false;

                    Notification::make()
                        ->danger()
                        ->title(__('mail_accounts.connection_failed'))
                        ->body($e->getMessage())
                        ->send();
                }
            });
    }

    /**
     * "Use config default (:value)" — shared by makeSectionSmtp()'s own fields and
     * ApplicationSettings' address/name (outside any shared section, so it calls this
     * directly). Null when there's nothing configured to name, so the field falls back
     * to Filament's own generic empty-state placeholder rather than claiming a default
     * exists when it doesn't.
     */
    public static function placeholderConfigDefault(mixed $value): ?string
    {
        return filled($value)
            ? __('settings.use_config_default', ['value' => $value])
            : null;
    }
}
