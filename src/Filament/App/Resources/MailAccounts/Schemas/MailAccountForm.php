<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\MailAccounts\Schemas;

use DirectoryTree\ImapEngine\Mailbox;
use DirectoryTree\ImapEngine\MailboxInterface;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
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
                        TagsInput::make('always_bcc')
                            ->label(__('mail_accounts.always_bcc'))
                            ->helperText(__('mail_accounts.always_bcc_helper'))
                            ->separator(',')
                            ->nestedRecursiveRules(['email']),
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
                        Select::make('assistants')
                            ->label(__('mail_accounts.assistants'))
                            ->helperText(__('mail_accounts.assistants_helper'))
                            ->relationship(
                                'assistants',
                                'name',
                                modifyQueryUsing: fn (Builder $query): Builder => $query->whereKey(auth()->user()->getTenants(Filament::getCurrentOrDefaultPanel())->modelKeys()),
                            )
                            ->multiple()
                            ->preload()
                            ->default(fn (): array => array_filter([Filament::getTenant()?->getKey()])),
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
     * Picks templates/drafts/sent from a set of discovered folders, never overriding a field that already
     * holds a value. Pure and Filament-free, so it is unit tested without an IMAP connection.
     *
     * The server's RFC 6154 SPECIAL-USE flags (\Drafts, \Sent) win where present. Templates have no such
     * flag, so name matching is the only signal for them and the fallback for drafts/sent.
     *
     * @param  Collection<int, array{path: string, flags: string[]}>  $folders
     * @param  array<string, string|null>  $current  current form values, keyed by field name
     * @return array<string, string> only the fields that should be set
     */
    public static function selectStandardFolders(Collection $folders, array $current): array
    {
        $selected = [];

        // By reference: a folder found by its flag must not be replaced by one found by its name.
        $isBlank = function (string $field) use ($current, &$selected): bool {
            return blank($current[$field] ?? null) && blank($selected[$field] ?? null);
        };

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
     * Fills host, port and encryption only while the relevant host field is blank; IMAP and SMTP are
     * independent. Three layers, cheapest first: MailProviderPresets' static table, MailAutodiscovery's
     * per-domain DNS/autoconfig lookup (a network round trip), then the imap.{domain}/smtp.{domain}
     * convention.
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
                    // Same dehydrated()-on-blank pattern as UserForm's password field, plus EditMailAccount's
                    // mutateFormDataBeforeFill(): AssistantMailAccount's 'encrypted' cast returns the real plaintext,
                    // unlike the 'hashed' cast of User::password.
                    ->dehydrated(fn (?string $state): bool => filled($state))
                    ->placeholder(fn (string $operation): ?string => $operation === 'create' ? null : __('mail_accounts.password_placeholder'))
                    ->live(onBlur: true)
                    // Same-account IMAP/SMTP credentials are the common case: copied across like the host, port and
                    // encryption defaults, only while smtp_password is blank. Create-only: on edit a blank smtp_password
                    // field does not mean "no password" (mutateFormDataBeforeFill keeps the stored one out of the form),
                    // and copying would overwrite it.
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
     * Connects and lists the real folders: the core of "Test IMAP", also called by
     * EditMailAccount::mount() to repopulate discoveredFolders and re-check the stored credentials.
     *
     * Takes an already-built mailbox, so each caller supplies its own connection: a fresh Mailbox::make()
     * from the form's live values for the Action, the account's registered mailbox() for mount()
     * (fakeable with Imap::fake() in tests). Throws on failure; each caller decides what that means (the
     * Action shows the message, mount() resets imapVerified).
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
     * $required is false for ApplicationSettings: a blank app-wide SMTP override is valid (it falls
     * through to config('mail.*')), unlike an AssistantMailAccount without working SMTP. It also gates the
     * config('mail.mailers.smtp.*') placeholders, since an AssistantMailAccount has no config-level
     * fallback to name.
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
     * "Use config default (:value)", shared by makeSectionSmtp()'s fields and ApplicationSettings'
     * address/name. Null when nothing is configured to name, so the field keeps Filament's generic
     * empty-state placeholder.
     */
    public static function placeholderConfigDefault(mixed $value): ?string
    {
        return filled($value)
            ? __('settings.use_config_default', ['value' => $value])
            : null;
    }
}
