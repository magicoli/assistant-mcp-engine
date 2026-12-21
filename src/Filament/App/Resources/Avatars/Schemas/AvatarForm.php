<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\Avatars\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;
use Magicoli\AssistantMcpEngine\Models\Assistant;

class AvatarForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->inlineLabel(true)
            ->components([
                Section::make(__('avatars.login'))
                    ->description(__('avatars.login_description'))
                    ->aside()
                    ->schema([
                        Toggle::make('enabled')
                            ->label(__('avatars.enabled'))
                            ->default(true),
                        TextInput::make('login_uri')
                            ->label(__('avatars.login_uri'))
                            ->helperText(__('avatars.login_uri_helper'))
                            ->placeholder('http://grid.example.org:8002')
                            ->url()
                            ->required()
                            ->maxLength(255),
                        TextInput::make('first_name')
                            ->label(__('avatars.first_name'))
                            ->required()
                            ->maxLength(255)
                            // Same grid and name twice in one assistant would be the same account.
                            ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Get $get): Unique => $rule
                                ->where('assistant_id', Assistant::current()?->getKey())
                                ->where('login_uri', $get('login_uri'))
                                ->where('last_name', $get('last_name')))
                            ->validationMessages(['unique' => __('avatars.already_exists')]),
                        TextInput::make('last_name')
                            ->label(__('avatars.last_name'))
                            ->required()
                            ->maxLength(255),
                        // The connector's grid client sends at most 16 characters, as viewers do.
                        static::secretInput('password', __('avatars.password'))
                            ->maxLength(16)
                            ->helperText(__('avatars.password_helper')),
                        TextInput::make('start_location')
                            ->label(__('avatars.start_location'))
                            ->helperText(__('avatars.start_location_helper'))
                            ->default('last')
                            ->required()
                            ->maxLength(255),
                    ]),
                Section::make(__('avatars.connector'))
                    ->description(__('avatars.connector_description'))
                    ->aside()
                    ->schema([
                        TextInput::make('connector_url')
                            ->label(__('avatars.connector_url'))
                            ->placeholder('http://connector.example.org:8999/mcp')
                            ->url()
                            ->required()
                            ->maxLength(255),
                        static::secretInput('connector_token', __('avatars.connector_token'), required: false),
                        Select::make('tool_role')
                            ->label(__('avatars.tool_role'))
                            ->helperText(__('avatars.tool_role_helper'))
                            ->options(fn (): array => collect(config('assistant-mcp-engine.avatar_tools.roles', []))
                                ->keys()
                                ->mapWithKeys(fn (string $role): array => [$role => __("avatars.roles.{$role}")])
                                ->all())
                            ->default('host')
                            ->placeholder(__('avatars.tool_role_none')),
                        TagsInput::make('extra_tools')
                            ->label(__('avatars.extra_tools'))
                            ->helperText(__('avatars.extra_tools_helper'))
                            ->placeholder('photo_take')
                            ->nestedRecursiveRules(['string', 'regex:/^[A-Za-z0-9_-]+$/', 'max:64']),
                    ]),
                Section::make(__('avatars.identity'))
                    ->description(__('avatars.identity_description'))
                    ->aside()
                    ->schema([
                        TextInput::make('group_tag')
                            ->label(__('avatars.group_tag'))
                            ->helperText(__('avatars.group_tag_helper'))
                            ->maxLength(255),
                        TextInput::make('hover_text')
                            ->label(__('avatars.hover_text'))
                            ->helperText(__('avatars.hover_text_helper'))
                            // llSetText() keeps the first 254 bytes.
                            ->maxLength(254),
                    ]),
                Section::make(__('avatars.chat'))
                    ->aside()
                    ->schema([
                        Toggle::make('wake_on_first_name')
                            ->label(__('avatars.wake_on_first_name'))
                            ->helperText(__('avatars.wake_on_first_name_helper'))
                            ->default(false),
                        TextInput::make('follow_up_seconds')
                            ->label(__('avatars.follow_up_seconds'))
                            ->helperText(__('avatars.follow_up_seconds_helper'))
                            ->suffix(__('avatars.seconds'))
                            ->integer()
                            ->minValue(0)
                            ->default(0)
                            ->required(),
                        TextInput::make('spending_cap')
                            ->label(__('avatars.spending_cap'))
                            ->helperText(__('avatars.spending_cap_helper'))
                            ->prefix('$')
                            ->suffix(__('avatars.per_day'))
                            ->numeric()
                            ->minValue(0),
                    ]),
            ]);
    }

    /**
     * A secret is written, never read back: EditAvatar::mutateFormDataBeforeFill() keeps the stored value
     * out of the form, and a blank field on edit keeps it unchanged (same pattern as MailAccountForm's
     * passwords).
     */
    private static function secretInput(string $name, string $label, bool $required = true): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->password()
            ->revealable()
            ->autocomplete('new-password')
            ->required(fn (string $operation): bool => $required && $operation === 'create')
            ->dehydrated(fn (?string $state): bool => filled($state))
            ->placeholder(fn (string $operation): ?string => $operation === 'create' ? null : __('avatars.secret_placeholder'));
    }
}
