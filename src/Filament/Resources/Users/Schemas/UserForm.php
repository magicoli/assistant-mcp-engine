<?php

namespace Magicoli\AssistantMcpEngine\Filament\Resources\Users\Schemas;

use Magicoli\AssistantMcpEngine\Filament\Concerns\AiProviderModelFields;
use Magicoli\AssistantMcpEngine\Filament\Concerns\AssistantContextFields;
use Magicoli\AssistantMcpEngine\Support\LocaleOptions;
use Magicoli\AssistantMcpEngine\Support\LocalizedDate;
use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->inlineLabel(true)
            ->components([
                // The same column, disk and directory as the profile form: an avatar set here
                // shows there, and the other way round.
                Section::make(__('filament-edit-profile::default.profile_information'))
                    ->inlineLabel(true)
                    ->aside()
                    ->schema([
                        FileUpload::make('avatar_url')
                            ->label(__('common.avatar'))
                            ->avatar()
                            ->image()
                            ->imageEditor()
                            ->disk(config('filament-edit-profile.disk', 'public'))
                            ->directory(filament('filament-edit-profile')->getAvatarDirectory()),
                        TextInput::make('name')
                            ->label(__('filament-edit-profile::default.name'))
                            ->required(),
                        TextInput::make('email')
                            ->label(__('filament-edit-profile::default.email'))
                            ->email()
                            // Not readonly() — that turned out to stick permanently, undone by any
                            // Livewire re-render elsewhere in the form. autocomplete() is what
                            // Filament actually provides for this: it keeps the browser from
                            // offering the ADMIN's own saved credentials on a form that's usually
                            // open for someone else, without ever blocking typing.
                            ->autocomplete('off')
                            ->required(),
                        TextInput::make('password')
                            ->label(__('filament-edit-profile::default.password'))
                            ->password()
                            ->revealable()
                            ->autocomplete('new-password')
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->placeholder(fn (string $operation): ?string => $operation === 'create' ? null : __('users.password_placeholder'))
                            ->dehydrated(fn (?string $state): bool => filled($state)),
                        Toggle::make('is_admin')
                            ->label(__('users.is_admin')),
                    ]),
                Section::make(__('common.ai_provider'))
                    ->aside()
                    ->inlineLabel(false)
                    ->schema([
                        ...AiProviderModelFields::make(
                            'options.ai.default',
                            'options.ai.model',
                            'options.ai.models',
                            '',
                            'app',
                        ),
                        Section::make(__('users.personal_info_title'))
                            ->contained(false)
                            ->collapsible(true)
                            ->collapsed()
                            ->description(__('users.personal_info_helper'))
                            ->schema([
                                Select::make('locale')
                                    ->label(__('filament-edit-profile::default.locale'))
                                    ->options(LocaleOptions::localesNative()),
                                AssistantContextFields::timezone('options.timezone', 'app'),
                                AssistantContextFields::notes('options.ai.notes'),
                                // filament-edit-profile's own profile form uses a ColorPicker here and feeds the
                                // raw value to FilamentColor::register(['primary' => ...]) — it wants a hex
                                // string, not one of Color.php's palette names.
                            ]),
                    ]),
                Section::make(__('common.dates'))
                    ->aside()
                    ->schema([
                        // created_at/updated_at: nothing to edit them for, so a plain read-only
                        // entry (not a picker) rather than a field that looks editable but isn't.
                        TextEntry::make('created_at')
                            ->label(__('common.created_at'))
                            ->dateTime(LocalizedDate::dateTime()),
                        TextEntry::make('updated_at')
                            ->label(__('common.updated_at'))
                            ->dateTime(LocalizedDate::dateTime()),
                        DateTimePicker::make('email_verified_at')
                            ->label(__('users.email_verified_at'))
                            ->native(false)
                            ->displayFormat(LocalizedDate::dateTime())
                            // live(): so clearing the date switches this straight back to the
                            // button, not just setting it via the action below.
                            ->live()
                            // suffixAction()/suffixActions() default to an icon-only affix (the
                            // label becomes a tooltip) — ->button() overrides that default view
                            // with an ordinary labelled button, still in the same suffix slot.
                            ->suffixActions([
                                Action::make('setEmailVerifiedNow')
                                    ->label(__('users.mark_as_verified'))
                                    ->button()
                                    ->visible(fn (Get $get): bool => blank($get('email_verified_at')))
                                    ->action(fn (Set $set) => $set('email_verified_at', now())),
                                Action::make('emailVerified')
                                    ->label(__('users.email_verified_at'))
                                    ->icon('ri-checkbox-circle-fill')
                                    ->iconButton()
                                    ->color('success')
                                    ->disabled()
                                    ->visible(fn (Get $get): bool => filled($get('email_verified_at'))),
                            ]),
                    ]),
                Section::make(__('users.custom_fields'))
                    ->aside()
                    ->contained(false)
                    ->schema([
                        KeyValue::make('custom_fields')
                            ->inlineLabel(false)
                            ->hiddenLabel(),
                    ]),
            ]);
    }
}
