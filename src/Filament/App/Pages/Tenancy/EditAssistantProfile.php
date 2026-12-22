<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Pages\Tenancy;

use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\CodeEntry;
use Filament\Pages\Tenancy\EditTenantProfile;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Laravel\Passport\Token;
use Magicoli\AssistantMcpEngine\Filament\Concerns\AssistantContextFields;
use Magicoli\AssistantMcpEngine\Filament\Concerns\CuratedAiModelField;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAiModelOption;
use Magicoli\AssistantMcpEngine\Support\Ai\ResolveAiModel;
use Magicoli\AssistantMcpEngine\Support\AiProviderOptions;
use Phiki\Grammar\Grammar;

/**
 * The Assistant's own identity page, and the destination of the tenant menu (registered via
 * ->tenantProfile()).
 */
class EditAssistantProfile extends EditTenantProfile
{
    public static function getLabel(): string
    {
        return __('assistants.profile.title');
    }

    public function form(Schema $schema): Schema
    {
        $assistant = $this->assistant();

        return $schema
            ->inlineLabel()
            ->components([
                Section::make(__('assistants.profile_info'))
                    ->aside()
                    ->description(__('assistants.profile_info_helper'))
                    ->inlineLabel(false)
                    ->schema([
                        SpatieMediaLibraryFileUpload::make('avatar')
                            ->label(__('common.avatar'))
                            ->collection(Assistant::AVATAR_COLLECTION)
                            ->avatar()
                            ->image(),
                        TextInput::make('name')
                            ->label(__('assistants.name'))
                            ->required(),
                        AssistantContextFields::slug(),
                    ]),
                Section::make(__('common.ai_provider'))
                    ->aside()
                    ->description(__('assistants.profile.ai_provider_helper'))
                    ->inlineLabel(false)
                    ->schema([
                        CuratedAiModelField::make(
                            'options.ai.default_option_id',
                            __('common.ai_provider'),
                            null,
                            fn (): string => $this->inheritedModelLabel(fn () => ResolveAiModel::default(auth()->user(), null)),
                        ),
                        CuratedAiModelField::make(
                            'options.ai.failover_option_id',
                            __('assistants.profile.ai_failover'),
                            __('assistants.profile.ai_failover_helper'),
                            fn (): string => $this->inheritedModelLabel(fn () => ResolveAiModel::failover(auth()->user(), null)),
                        ),
                        // A key is written, never read back: the form holds none of the stored ones.
                        Select::make('provider_key.provider')
                            ->label(__('assistants.profile.provider_key'))
                            ->helperText(fn (): string => __('assistants.profile.provider_key_helper', [
                                'providers' => collect(array_keys(array_filter($this->tenant->provider_keys ?? [])))
                                    ->map(fn (string $provider): string => AiProviderOptions::labels()[$provider] ?? $provider)
                                    ->implode(', ') ?: __('assistants.profile.provider_key_none'),
                            ]))
                            ->options(AiProviderOptions::labels()),
                        TextInput::make('provider_key.key')
                            ->label(__('assistants.profile.provider_key_value'))
                            ->password()
                            ->requiredWith('provider_key.provider'),
                        TagsInput::make('options.ai.web_fetch_domains')
                            ->label(__('assistants.profile.web_fetch_domains'))
                            ->helperText(__('assistants.profile.web_fetch_domains_helper'))
                            ->placeholder('example.com')
                            ->splitKeys([' ', ','])
                            ->nestedRecursiveRules(['regex:/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i'])
                            ->dehydrateStateUsing(fn (?array $state): ?array => array_values(array_unique(array_map(strtolower(...), $state ?? []))) ?: null),
                        Section::make(__('users.personal_info_title'))
                            ->contained(false)
                            ->collapsible(true)
                            ->description(__('users.personal_info_helper'))
                            ->schema([
                                AssistantContextFields::timezone('options.timezone', 'user'),
                                AssistantContextFields::notes('options.ai.notes')
                                    ->columnSpanFull()
                                    ->autosize(),
                            ]),
                    ]),
                Section::make(__('assistants.profile.files_title'))
                    ->aside()
                    ->description(__('assistants.profile.files_helper'))
                    ->inlineLabel(false)
                    ->schema([
                        TextInput::make('nextcloud_login')
                            ->label(__('assistants.profile.nextcloud_login')),
                        TextInput::make('nextcloud_password')
                            ->label(__('assistants.profile.nextcloud_password'))
                            ->helperText(__('assistants.profile.nextcloud_password_helper'))
                            ->password()
                            ->dehydrated(fn (?string $state): bool => filled($state)),
                    ]),
                ...$this->appSections(),
                Section::make(__('assistants.profile.mcp_title'))
                    ->description(__('assistants.profile.mcp_description'))
                    ->schema([
                        // OAuth-capable clients (Claude, Mistral's Vibe) only need this URL: their "Add custom connector"
                        // flow handles discovery, dynamic registration (routes/ai.php) and consent. Not persisted.
                        TextInput::make('mcp_oauth_url')
                            ->label(__('assistants.profile.mcp_oauth_label'))
                            ->helperText(__('assistants.profile.mcp_oauth_helper'))
                            ->afterStateHydrated(fn (TextInput $component) => $component->state(
                                $assistant->oauthUrl()
                            ))
                            ->dehydrated(false)
                            ->readOnly()
                            ->copyable(),

                        // For clients without OAuth support, bridged through mcp-remote (needs Node.js/npx): Claude Desktop
                        // only runs local "command" servers, not a url+headers entry. http:// with --allow-http in local dev
                        // only, since Node does not trust a mkcert certificate.
                        //
                        // A single entry to merge into an existing config, not wrapped in {"mcpServers": {...}} (the helper
                        // text explains the wrapper). Its key is built from a fresh slug of the current name, not
                        // $assistant->slug, which the owner can set to anything.
                        CodeEntry::make('mcp_config')
                            ->grammar(Grammar::Json)
                            ->label(__('assistants.profile.mcp_config'))
                            ->helperText(new HtmlString(
                                e(__('assistants.profile.mcp_config_helper')).' '.
                                '<a href="'.e(route('filament.app.pages.edit-profile', ['tenant' => $this->tenant])).'">'.
                                e(__('assistants.profile.mcp_token_link')).'</a>'
                            ))
                            ->copyable()
                            // An Entry (unlike a Field) has no form data to hydrate from, so it's
                            // never dehydrated (Entry::isDehydrated() is hard-coded false) and
                            // afterStateHydrated() — a Field-only hook — is simply never called
                            // for one. state()/getStateUsing() is an Entry's own equivalent: a
                            // computed value read straight at render time.
                            ->state(function () use ($assistant): string {
                                $url = $assistant->oauthUrl();
                                $args = ['mcp-remote@latest'];

                                if (app()->isLocal()) {
                                    $args[] = Str::replaceFirst('https://', 'http://', $url);
                                    $args[] = '--allow-http';
                                } else {
                                    $args[] = $url;
                                }

                                $args[] = '--header';
                                $args[] = 'Authorization:${AUTH_HEADER}';

                                return json_encode('personal-assistant-'.Str::slug($assistant->name)).': '.json_encode([
                                    'command' => 'npx',
                                    'args' => $args,
                                    'env' => [
                                        'AUTH_HEADER' => 'Bearer YOUR_API_TOKEN',
                                    ],
                                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
                            }),
                    ]),
            ]);
    }

    /**
     * Sections a host app adds to this page, from a subclass.
     *
     * @return array<int, Section>
     */
    protected function appSections(): array
    {
        return [];
    }

    /**
     * The current Assistant. This page is meant for hosts using the 'tenant' resolution strategy.
     */
    private function assistant(): Assistant
    {
        return Assistant::current();
    }

    /**
     * What this field would resolve to if left blank, as a readable placeholder: the user's choice, or the
     * app's designated default/failover row. $resolver walks the cascade (see ResolveAiModel).
     *
     * @param  Closure(): (array{0: ?string, 1: ?string}|null)  $resolver
     */
    private function inheritedModelLabel(Closure $resolver): string
    {
        $result = $resolver();

        if ($result === null || $result[0] === null) {
            return __('common.none');
        }

        [$provider, $model] = $result;

        $label = AssistantAiModelOption::where('provider', $provider)->where('model', $model)->first()?->display_label
            ?? (AiProviderOptions::options()[$provider] ?? $provider).($model ? "/{$model}" : '');

        return __('common.inherited_value', ['value' => $label]);
    }

    private ?string $slugBeforeSave = null;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->slugBeforeSave = $this->tenant->slug;

        // The form holds some options only: the others (Talk, say) stay as they are.
        if (array_key_exists('options', $data)) {
            $data['options'] = [...($this->tenant->options ?? []), ...($data['options'] ?? [])];
        }

        ['provider' => $provider, 'key' => $key] = [...['provider' => null, 'key' => null], ...($data['provider_key'] ?? [])];
        unset($data['provider_key']);

        if (filled($provider) && filled($key)) {
            $data['provider_keys'] = [...($this->tenant->provider_keys ?? []), $provider => $key];
        }

        return $data;
    }

    /**
     * The page URL is keyed by the tenant slug: after a save that changes it, the browser would sit on a
     * stale URL and 404 on refresh. Redirects only when the slug changed.
     */
    protected function getRedirectUrl(): ?string
    {
        if ($this->tenant->slug === $this->slugBeforeSave) {
            return null;
        }

        return static::getUrl(tenant: $this->tenant);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('save')
                ->label(__('common.save'))
                ->action('save')
                ->keyBindings(['mod+s'])
                // A client connected through OAuth has the current slug in its MCP server URL: changing the slug
                // breaks that connection until it is reconnected. Only worth an interruption when the slug changes
                // and something could break.
                ->requiresConfirmation(fn (): bool => ($this->data['slug'] ?? null) !== $this->tenant->slug
                    && $this->hasActiveConnectedApps())
                ->modalHeading(__('assistants.profile.slug_change_warning_heading'))
                ->modalDescription(__('assistants.profile.slug_change_warning_description'))
                ->modalSubmitActionLabel(__('common.save')),
        ];
    }

    /**
     * The owner's active Passport tokens. Tokens are not tied to one assistant (an OAuth grant is "use
     * this server"), so this is the closest signal available that a client is connected.
     */
    private function hasActiveConnectedApps(): bool
    {
        return Token::query()
            ->where('user_id', $this->tenant->owner_id)
            ->where('revoked', false)
            ->exists();
    }

    protected function getFormActions(): array
    {
        return [];
    }
}
