<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Pages\Tenancy;

use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\CodeEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Tenancy\EditTenantProfile;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Laravel\Passport\Token;
use Magicoli\AssistantMcpEngine\Filament\Concerns\AssistantContextFields;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAiModelOption;
use Magicoli\AssistantMcpEngine\Support\Ai\ModelScope;
use Magicoli\AssistantMcpEngine\Support\Ai\ModelUse;
use Magicoli\AssistantMcpEngine\Support\Ai\ResolveAiModel;
use Magicoli\AssistantMcpEngine\Support\AiProviderOptions;
use Phiki\Grammar\Grammar;

/**
 * The Assistant's own identity page, and the destination of the tenant menu (registered via
 * ->tenantProfile()). Its sections are sub-items of the sidebar (see navigation()), not tabs on the page.
 */
class EditAssistantProfile extends EditTenantProfile
{
    protected Width|string|null $maxContentWidth = Width::Full;

    /**
     * The page's sections, in order: the key of the tab => the translation key of its label.
     *
     * @return array<string, string>
     */
    public static function sections(): array
    {
        return [
            'identity' => 'assistants.profile_info',
            'models' => 'assistants.models.title',
            'keys' => 'assistants.keys.title',
            'web' => 'assistants.profile.web_title',
            'files' => 'assistants.profile.files_title',
            ...static::appSections(),
            'connect' => 'assistants.profile.mcp_title',
        ];
    }

    /**
     * Sections a host app adds, from a subclass: one per tab of appTabs(), same key.
     *
     * @return array<string, string>
     */
    protected static function appSections(): array
    {
        return [];
    }

    /** The sidebar entry of the page and its sections, for the panel's ->navigationItems(). */
    public static function navigation(): NavigationItem
    {
        $here = fn (): bool => request()->routeIs(static::getRouteName());

        return NavigationItem::make()
            ->key('assistant-profile')
            ->label(fn (): string => static::getLabel())
            ->icon('ri-robot-2-line')
            ->url(fn (): ?string => ($tenant = Filament::getTenant()) ? static::getUrl(tenant: $tenant) : null)
            ->visible(fn (): bool => ($tenant = Filament::getTenant()) !== null && static::canView($tenant))
            ->isActiveWhen($here)
            ->childItems(collect(static::sections())
                ->map(fn (string $label, string $key): NavigationItem => NavigationItem::make()
                    ->key("assistant-profile-{$key}")
                    ->label(fn (): string => __($label))
                    ->url(fn (): ?string => ($tenant = Filament::getTenant()) ? static::getUrl(['tab' => $key], tenant: $tenant) : null)
                    ->isActiveWhen(fn (): bool => $here() && static::currentSection() === $key))
                ->values()
                ->all());
    }

    /** The section the address asks for, the first one when it names none that exists. */
    protected static function currentSection(): string
    {
        $asked = request()->query('tab');

        return is_string($asked) && array_key_exists($asked, static::sections()) ? $asked : array_key_first(static::sections());
    }

    public static function getLabel(): string
    {
        return __('assistants.profile.title');
    }

    public function form(Schema $schema): Schema
    {
        $assistant = $this->assistant();

        return $schema
            ->components([
                // The tab bar itself is hidden (app.css): the sidebar shows the sections.
                Tabs::make()
                    ->extraAttributes(['class' => 'tabs-in-sidebar'])
                    ->persistTabInQueryString()
                    ->columnSpanFull()
                    ->tabs([
                        Tab::make(__('assistants.profile_info'))
                            ->key('identity', isInheritable: false)
                            ->inlineLabel()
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
                                AssistantContextFields::timezone('options.timezone', 'user'),
                                AssistantContextFields::gender('options.gender'),
                                AssistantContextFields::about('options.ai.notes')
                                    ->autosize(),
                                AssistantContextFields::visitorNotes('options.ai.visitor_notes'),
                            ]),
                        Tab::make(__('assistants.models.title'))
                            ->key('models', isInheritable: false)
                            ->schema([...$this->withoutRows(), $this->modelsTable(), $this->expertsTable()]),
                        Tab::make(__('assistants.keys.title'))
                            ->key('keys', isInheritable: false)
                            ->schema([$this->keysTable()]),
                        Tab::make(__('assistants.profile.web_title'))
                            ->key('web', isInheritable: false)
                            ->schema([
                                TagsInput::make('options.ai.web_fetch_domains')
                                    ->label(__('assistants.profile.web_fetch_domains'))
                                    ->helperText(__('assistants.profile.web_fetch_domains_helper'))
                                    ->placeholder('example.com')
                                    ->splitKeys([' ', ','])
                                    ->nestedRecursiveRules(['regex:/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i'])
                                    ->dehydrateStateUsing(fn (?array $state): ?array => array_values(array_unique(array_map(strtolower(...), $state ?? []))) ?: null),
                                Toggle::make('options.ai.web_search')
                                    ->label(__('assistants.profile.web_search')),
                                Toggle::make('options.ai.web_open')
                                    ->label(__('assistants.profile.web_open'))
                                    ->helperText(__('assistants.profile.web_open_helper')),
                            ]),
                        Tab::make(__('assistants.profile.files_title'))
                            ->key('files', isInheritable: false)
                            ->inlineLabel()
                            ->schema([
                                TextInput::make('nextcloud_login')
                                    ->label(__('assistants.profile.nextcloud_login')),
                                TextInput::make('nextcloud_password')
                                    ->label(__('assistants.profile.nextcloud_password'))
                                    ->placeholder(__('assistants.profile.unchanged'))
                                    ->password()
                                    ->dehydrated(fn (?string $state): bool => filled($state)),
                            ]),
                        ...$this->appTabs(),
                        Tab::make(__('assistants.profile.mcp_title'))
                            ->key('connect', isInheritable: false)
                            ->schema([$this->mcpSection($assistant)]),
                    ]),
            ]);
    }

    private function mcpSection(Assistant $assistant): Section
    {
        return Section::make()
            ->contained(false)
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
            ]);
    }

    /**
     * The Models table: what the assistant uses a model for, where, and which one. A use without a row
     * falls back to the owner's own choice, then the app's.
     */
    private function modelsTable(): Repeater
    {
        return Repeater::make('options.ai.models')
            ->hiddenLabel()
            ->table([
                TableColumn::make(__('assistants.models.use')),
                TableColumn::make(__('assistants.models.scope')),
                TableColumn::make(__('common.ai_provider')),
                TableColumn::make(__('common.model')),
                TableColumn::make(__('assistants.models.input_limit')),
                TableColumn::make(__('assistants.models.output_limit')),
                TableColumn::make(__('assistants.models.reasoning_effort')),
            ])
            ->schema([
                Select::make('use')
                    ->label(__('assistants.models.use'))
                    ->options(fn (Get $get): array => $this->uses($get('../../experts') ?? []))
                    ->required()
                    ->selectablePlaceholder(false)
                    ->native(false),
                Select::make('scope')
                    ->label(__('assistants.models.scope'))
                    ->options(ModelScope::class)
                    ->default(ModelScope::All->value)
                    ->required()
                    ->selectablePlaceholder(false)
                    ->native(false),
                Select::make('provider')
                    ->label(__('common.ai_provider'))
                    // A row's provider that lost its key still shows by name, and asks for another.
                    ->options(fn (?string $state): array => [
                        ...$this->usableProviders(),
                        ...(filled($state) ? [$state => AiProviderOptions::labels()[$state] ?? $state] : []),
                    ])
                    ->in(fn (): array => array_keys($this->usableProviders()))
                    ->validationMessages(['in' => __('assistants.models.no_key')])
                    ->selectablePlaceholder(false)
                    ->afterStateHydrated(fn (Select $component, Get $get) => $component->state(AssistantAiModelOption::find($get('option_id'))?->provider))
                    ->dehydrated(false)
                    ->required()
                    ->native(false)
                    ->live()
                    ->afterStateUpdated(fn (Set $set) => $set('option_id', null)),
                Select::make('option_id')
                    ->label(__('common.model'))
                    ->options(fn (Get $get): array => AssistantAiModelOption::availableForAssistants()->get()
                        ->where('provider', $get('provider'))
                        ->mapWithKeys(fn (AssistantAiModelOption $option): array => [$option->id => $option->label ?: $option->model])
                        ->all())
                    ->disabled(fn (Get $get): bool => blank($get('provider')))
                    ->required()
                    ->selectablePlaceholder(false)
                    ->native(false),
                TextInput::make('input_limit')
                    ->label(__('assistants.models.input_limit'))
                    ->integer()
                    ->minValue(1000)
                    ->placeholder(__('assistants.models.limit_default'))
                    ->suffix(__('assistants.models.tokens'))
                    // A blank limit is no key at all: the row keeps its default.
                    ->dehydrated(fn (?string $state): bool => filled($state)),
                TextInput::make('output_limit')
                    ->label(__('assistants.models.output_limit'))
                    ->integer()
                    ->minValue(256)
                    ->placeholder(__('assistants.models.limit_default'))
                    ->suffix(__('assistants.models.tokens'))
                    // A blank limit is no key at all: the row keeps its default.
                    ->dehydrated(fn (?string $state): bool => filled($state)),
                Select::make('reasoning_effort')
                    ->label(__('assistants.models.reasoning_effort'))
                    ->options(['low' => 'low', 'medium' => 'medium', 'high' => 'high'])
                    ->placeholder(__('assistants.models.limit_default'))
                    ->dehydrated(fn (?string $state): bool => filled($state)),
            ])
            ->defaultItems(0)
            ->reorderable(false)
            ->addActionLabel(__('assistants.models.add'))
            ->rule(fn (): Closure => function (string $attribute, mixed $rows, Closure $fail): void {
                $pairs = collect($rows)->map(fn (array $row): string => ($row['use'] ?? '').'/'.($row['scope'] ?? ''));

                if ($pairs->duplicates()->isNotEmpty()) {
                    $fail(__('assistants.models.duplicate'));
                }
            });
    }

    /**
     * Providers a model row can use: one with a curated model and a key, the server's or the assistant's.
     *
     * @return array<string, string>
     */
    private function usableProviders(): array
    {
        $curated = AssistantAiModelOption::availableForAssistants()->pluck('provider')->unique();

        return collect(AiProviderOptions::labels())
            ->filter(fn (string $label, string $provider): bool => $curated->contains($provider)
                && (filled(config("ai.providers.{$provider}.key")) || filled($this->tenant->providerKey($provider))))
            ->all();
    }

    /**
     * The Keys table: one row per provider, the key it uses and the assistant's own key, masked with a
     * button to show it. An emptied field removes the own key.
     */
    private function keysTable(): Repeater
    {
        return Repeater::make('keys')
            ->hiddenLabel()
            ->table([
                TableColumn::make(__('common.ai_provider')),
                TableColumn::make(__('assistants.keys.status')),
                TableColumn::make(__('assistants.keys.key')),
            ])
            ->schema([
                Hidden::make('provider'),
                TextEntry::make('label')
                    ->hiddenLabel()
                    ->state(fn (Get $get): string => AiProviderOptions::labels()[$get('provider')] ?? (string) $get('provider')),
                TextEntry::make('status')
                    ->hiddenLabel()
                    ->badge()
                    ->state(fn (Get $get): string => $this->keyStatus((string) $get('provider')))
                    ->color(fn (Get $get): string => filled($this->tenant->providerKey((string) $get('provider'))) ? 'success' : 'gray'),
                TextInput::make('key')
                    ->hiddenLabel()
                    ->password()
                    ->revealable(),
            ])
            ->afterStateHydrated(fn (Repeater $component) => $component->state($this->keyRows()))
            ->addable(false)
            ->deletable(false)
            ->reorderable(false);
    }

    /**
     * @return array<string, array{provider: string, key: ?string}>
     */
    private function keyRows(): array
    {
        return collect(AiProviderOptions::labels())
            ->map(fn (string $label, string $provider): array => ['provider' => $provider, 'key' => $this->tenant->providerKey($provider)])
            ->all();
    }

    /** Whose key a provider uses: the assistant's own, the server's, or none. */
    private function keyStatus(string $provider): string
    {
        if (filled($this->tenant->providerKey($provider))) {
            return __('assistants.keys.own');
        }

        return filled(config("ai.providers.{$provider}.key")) ? __('assistants.keys.server') : __('assistants.keys.none');
    }

    /**
     * Tabs a host app adds to this page, from a subclass, each with its key in appSections().
     *
     * @return array<int, Tab>
     */
    protected function appTabs(): array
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
     * A resolved [provider, model] as a readable label, the curated row's when there is one.
     *
     * @param  array{0: ?string, 1: ?string}|null  $result
     */
    /**
     * The uses a model row may take: the built-in ones, then one per kind of background work.
     *
     * @param  array<int, array{name?: string, key?: string}>  $experts
     * @return array<string, string>
     */
    private function uses(array $experts): array
    {
        $uses = collect(ModelUse::cases())->mapWithKeys(fn (ModelUse $use): array => [$use->value => $use->getLabel()])->all();

        foreach ($experts as $expert) {
            if (filled($expert['name'] ?? null)) {
                $uses[ResolveAiModel::kindUse(($expert['key'] ?? null) ?: Str::slug($expert['name']))] = ModelUse::Task->getLabel().' : '.$expert['name'];
            }
        }

        return $uses;
    }

    /** The kinds of background work, each with when the assistant hands a task over as that kind. */
    private function expertsTable(): Repeater
    {
        return Repeater::make('options.ai.experts')
            ->label(__('assistants.models.experts'))
            ->table([
                TableColumn::make(__('assistants.models.expert_name')),
                TableColumn::make(__('assistants.models.expert_description')),
                TableColumn::make(__('assistants.models.expert_instructions')),
            ])
            ->schema([
                TextInput::make('name')->label(__('assistants.models.expert_name'))->required()->maxLength(40),
                Textarea::make('description')->label(__('assistants.models.expert_description'))->required()->rows(2)->autosize()->maxLength(4000),
                Textarea::make('instructions')->label(__('assistants.models.expert_instructions'))->rows(2)->autosize()->maxLength(20000),
                Hidden::make('key')->dehydrateStateUsing(fn (?string $state, Get $get): string => $state ?: Str::slug((string) $get('name'))),
            ])
            ->defaultItems(0)
            ->reorderable(false)
            ->live()
            ->addActionLabel(__('assistants.models.add_expert'));
    }

    /**
     * What a use without a row gets, as the turns resolve it (ResolveAiModel::withoutRow()): "Default" for
     * the conversation, "Fallback" for the failover.
     *
     * @return list<Text>
     */
    private function withoutRows(): array
    {
        return [
            Text::make(fn (): string => __('assistants.models.default', ['model' => $this->inheritedModelLabel(ResolveAiModel::withoutRow(ModelUse::Conversation, auth()->user()))])),
            Text::make(fn (): string => __('assistants.models.fallback', ['model' => $this->inheritedModelLabel(ResolveAiModel::withoutRow(ModelUse::Failover, auth()->user()))])),
        ];
    }

    private function inheritedModelLabel(?array $result): string
    {
        if ($result === null || $result[0] === null) {
            return __('common.none');
        }

        [$provider, $model] = $result;

        return AssistantAiModelOption::where('provider', $provider)->where('model', $model)->first()?->display_label
            ?? (AiProviderOptions::labels()[$provider] ?? $provider).($model ? "/{$model}" : '');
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

        $keys = collect($data['keys'] ?? [])
            ->filter(fn (array $row): bool => filled($row['key'] ?? null))
            ->mapWithKeys(fn (array $row): array => [$row['provider'] => trim($row['key'])])
            ->all();

        unset($data['keys']);
        $data['provider_keys'] = $keys ?: null;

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
