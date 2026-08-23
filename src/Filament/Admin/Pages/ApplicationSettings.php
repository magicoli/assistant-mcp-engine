<?php

namespace Magicoli\AssistantMcpEngine\Filament\Admin\Pages;

use Magicoli\AssistantMcpEngine\Filament\App\Resources\MailAccounts\Schemas\MailAccountForm;
use Magicoli\AssistantMcpEngine\Filament\Concerns\AssistantContextFields;
use Magicoli\AssistantMcpEngine\Filament\Concerns\HasMailAccountVerification;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Pages\SettingsPage;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;

/**
 * Application-wide settings, as opposed to anything scoped to one Assistant — that's what
 * distinguishes them, and what "General" would stop saying once other settings groups exist.
 */
class ApplicationSettings extends SettingsPage
{
    // Only the smtpVerified half is used here (see makeSectionSmtp() below) — there's no
    // IMAP section on this page, so imapVerified/discoveredFolders stay unused but harmless.
    use HasMailAccountVerification;

    protected static string|BackedEnum|null $navigationIcon = 'ri-list-settings-line';

    /**
     * The engine doesn't own the consuming app's settings class — same reasoning as
     * AssistantUser not owning the app's own User model. See settings()' own docblock
     * (Support/settings.php) and config('assistant-mcp-engine.general_settings_class').
     */
    public static function getSettings(): string
    {
        return config('assistant-mcp-engine.general_settings_class', 'App\\Settings\\GeneralSettings');
    }

    public function getTitle(): string
    {
        return __('settings.title');
    }

    // Navigation label is the same as title by default, but if  not explicitely
    // declared, the displayed label is not localized
    public static function getNavigationLabel(): string
    {
        $class = new static;

        return $class->getTitle();
    }

    public function form(Schema $schema): Schema
    {
        // Not the app's languages: those are config('app.locales')/config('app.locale'),
        // deployment settings — see App\Support\LocaleOptions. A locale editable here too made
        // this row a second source of truth config could never see, so it stays out.
        return $schema->inlineLabel()->columns(1)->components([
            Tabs::make()
                ->columnSpanFull()
                ->inlineLabel()
                ->tabs([
                    Tab::make(__('settings.general.label'))->schema([
                        AssistantContextFields::timezone('timezone'),
                    ]),
                    Tab::make(__('settings.email.label'))->schema([
                        // Same "above the fields, not next to an aside label" placement as
                        // MailAccountForm's own folders_description — see its docblock.
                        TextEntry::make('email_description')
                            ->hiddenLabel()
                            ->inlineLabel(false)
                            ->extraAttributes(['class' => 'fi-section-header-description'])
                            ->state(__('settings.email.description')),
                        TextInput::make('address')
                            ->label(__('mail_accounts.from_address'))
                            ->email()
                            ->placeholder(MailAccountForm::placeholderConfigDefault(config('mail.from.address'))),
                        TextInput::make('name')
                            ->label(__('mail_accounts.from_name'))
                            ->placeholder(MailAccountForm::placeholderConfigDefault(config('mail.from.name'))),
                        // IMAP not needed yet — this only sends (account confirmation, password
                        // resets, notifications), it doesn't read anything. makeSectionSmtp()
                        // is the same section MailAccountForm itself uses, unmodified: its field
                        // names (smtp_host, smtp_port, ...) match GeneralSettings' own properties
                        // one for one, so it binds here exactly as it does to an AssistantMailAccount.
                        MailAccountForm::makeSectionSmtp($schema, required: false),
                    ]),
                ]),
        ]);
    }

    // Same house convention as every other form: Save grouped with the other header actions,
    // never left at the bottom where a longer form (or, elsewhere, a competing Delete button)
    // could bury it — see two-way-ticket's EditTicket for the reference implementation.
    protected function getHeaderActions(): array
    {
        return [
            Action::make('save')->label(__('common.save'))->action('save')->keyBindings(['mod+s']),
        ];
    }

    public function getFormActions(): array
    {
        return [];
    }
}
