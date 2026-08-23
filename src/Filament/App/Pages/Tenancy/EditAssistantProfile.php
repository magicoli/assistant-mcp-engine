<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Pages\Tenancy;

use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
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
use Magicoli\AssistantMcpEngine\Models\AssistantAiModelOption;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Support\Ai\ResolveAiModel;
use Magicoli\AssistantMcpEngine\Support\AiProviderOptions;
use Phiki\Grammar\Grammar;

/**
 * The Assistant's own identity — "profile" is the odd word Filament uses for a tenant's
 * settings page, but here it fits: an Assistant genuinely has a name and a face.
 *
 * This is also the tenant menu's destination. Without it registered via ->tenantProfile(),
 * that menu opens onto nothing but the switcher itself.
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
                Section::make(__('assistants.profile.mcp_title'))
                    ->description(__('assistants.profile.mcp_description'))
                    ->schema([
                        // OAuth-capable clients (Claude, Mistral's Vibe — confirmed the only
                        // two mainstream ones with real custom-MCP support today) need nothing
                        // but this URL: native "Add custom connector" flows handle discovery,
                        // dynamic registration (routes/ai.php's Mcp::oauthRoutes()) and the
                        // consent screen themselves. Not persisted — see the identical note on
                        // mcp_config below.
                        TextInput::make('mcp_oauth_url')
                            ->label(__('assistants.profile.mcp_oauth_label'))
                            ->helperText(__('assistants.profile.mcp_oauth_helper'))
                            ->afterStateHydrated(fn (TextInput $component) => $component->state(
                                $assistant->oauthUrl()
                            ))
                            ->dehydrated(false)
                            ->readOnly()
                            ->copyable(),

                        // For clients without OAuth support: bridged via mcp-remote (needs
                        // Node.js/npx), not a direct url+headers entry — confirmed live (Claude
                        // Desktop rejected a url+headers entry outright; its config file only
                        // ever runs local "command" servers). mcp-remote is a real local bridge
                        // other stdio-only clients use for exactly this gap, and stays useful
                        // even with OAuth now wired up — a fallback for whatever OAuth doesn't
                        // reach.
                        //
                        // http:// + --allow-http only in local dev: Node's own certificate store
                        // doesn't trust a local mkcert-style certificate the way the OS/browsers
                        // do (confirmed live: mcp-remote's own UNABLE_TO_VERIFY_LEAF_SIGNATURE).
                        // A real deployment's CA-signed certificate has no such gap, and this is
                        // private data — never downgrade off https there.
                        //
                        // Just the one entry, not wrapped in {"mcpServers": {...}}: someone who
                        // already has other servers configured only wants to merge this one in,
                        // not reconstruct their whole file — the helper text explains the wrapper
                        // for someone starting fresh instead.
                        //
                        // CodeEntry, not a Field: purely informational, computed from the
                        // assistant's own name/slug, never stored on the model — see its own
                        // ->state() below for why that's the right hook, not afterStateHydrated().
                        //
                        // The object key is "personal-assistant-{name}" ("personal-assistant-pam"),
                        // not the bare name or the URL's own slug: other entries in a real config
                        // (ssh, filesystem) are named for what they are, and a person could have
                        // more than one assistant — the app-identifying prefix says which service
                        // this is at a glance among unrelated servers, the name suffix says which
                        // assistant among more than one of these. A fresh slug of the CURRENT
                        // name, not $assistant->slug: the owner can set that to anything (see
                        // AssistantContextFields::slug()), so it can drift from the name.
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
     * Assistant::current() - same entry point as AssistantWidget/ToolsWidget. This page is meant
     * for a host using the 'tenant' resolution strategy (see config('assistant-mcp-engine.
     * resolve_assistant_by')), where it's always resolvable in practice: reached only through
     * the tenant menu of a panel that already has a tenant in scope. A host using the 'user'
     * strategy instead typically registers its own tenant-profile page for its own tenant model,
     * not this one.
     */
    private function assistant(): Assistant
    {
        return Assistant::current();
    }

    /**
     * What this field would resolve to if left blank here — the user's own choice, or the
     * app's designated default/failover row. $resolver already walks that whole cascade (see
     * ResolveAiModel), this just turns the result into a readable placeholder.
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

        return $data;
    }

    /**
     * This very page's URL is keyed by the tenant's slug (AppPanelProvider's
     * ->tenant(slugAttribute: 'slug')) — after a save that changes it, the browser is still on
     * the now-stale old URL, one refresh away from a 404. Only redirects when the slug actually
     * changed; every other save keeps EditTenantProfile's own default (no redirect at all).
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
                // A client connected via OAuth has this assistant's current slug baked into the
                // MCP server URL it's already configured with — changing the slug silently
                // breaks that connection until it's reconnected from this same page. Only worth
                // the interruption when the slug is actually about to change AND there's really
                // something that could break.
                ->requiresConfirmation(fn (): bool => ($this->data['slug'] ?? null) !== $this->tenant->slug
                    && $this->hasActiveConnectedApps())
                ->modalHeading(__('assistants.profile.slug_change_warning_heading'))
                ->modalDescription(__('assistants.profile.slug_change_warning_description'))
                ->modalSubmitActionLabel(__('common.save')),
        ];
    }

    /**
     * Passport tokens aren't tied to a specific assistant (an OAuth grant is "use this server",
     * not "use this one assistant" — see routes/ai.php's own OAuth design notes), so this is the
     * owner's own active tokens, the same ones they'd have used to connect a client here in the
     * first place — not a guarantee this exact assistant is what they're pointed at, but the
     * closest signal available without tracking per-assistant token usage.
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
