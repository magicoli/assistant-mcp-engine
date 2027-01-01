<?php

namespace Magicoli\AssistantMcpEngine\Models;

use Filament\Facades\Filament;
use Filament\Models\Contracts\HasAvatar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Database\Factories\AssistantFactory;
use Magicoli\AssistantMcpEngine\Models\Concerns\HasAvatarMedia;
use Spatie\MediaLibrary\HasMedia;

class Assistant extends Model implements HasAvatar, HasMedia
{
    use HasAvatarMedia;

    /** @use HasFactory<AssistantFactory> */
    use HasFactory;

    protected $fillable = ['name', 'slug', 'owner_id', 'options', 'nextcloud_login', 'nextcloud_password', 'talk_secret', 'provider_keys'];

    protected $hidden = ['nextcloud_password', 'talk_secret', 'provider_keys'];

    protected static function newFactory(): AssistantFactory
    {
        return AssistantFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'options' => 'array',
            'nextcloud_password' => 'encrypted',
            'talk_secret' => 'encrypted',
            'provider_keys' => 'encrypted:array',
        ];
    }

    /** The assistant's own key for an AI provider of config('ai.providers'), if it has one. */
    public function providerKey(string $provider): ?string
    {
        return $this->provider_keys[$provider] ?? null;
    }

    protected static function booted(): void
    {
        static::creating(function (Assistant $assistant): void {
            if (filled($assistant->slug)) {
                return;
            }

            $base = Str::slug($assistant->name) ?: 'assistant';
            $slug = $base;

            for ($suffix = 2; static::where('slug', $slug)->exists(); $suffix++) {
                $slug = "{$base}-{$suffix}";
            }

            $assistant->slug = $slug;
        });

        static::creating(function (Assistant $assistant): void {
            $assistant->owner_id ??= auth()->id();
        });
    }

    /**
     * The user this Assistant belongs to, distinct from membership (Spatie teams): everyone with a role
     * under an Assistant can work in it, only one person owns it. Resolved through
     * config('auth.providers.users.model'), since the engine never owns the app's User model.
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(config('auth.providers.users.model'), 'owner_id');
    }

    public function isOwnedBy(AssistantUser $user): bool
    {
        return $this->owner_id === $user->getAuthIdentifier();
    }

    /**
     * "Administrator" means the owner, the only privileged role for now (the other members share Spatie's
     * 'member' role, see RegisterAssistant::handleRegistration()). A method of its own rather than an
     * alias of isOwnedBy(), so a future admin tier changes one definition.
     */
    public function isAdministeredBy(AssistantUser $user): bool
    {
        return $this->isOwnedBy($user);
    }

    /** Same definition as isAdministeredBy(), as a query scope for bulk lookups. */
    public function scopeAdministeredBy(Builder $query, AssistantUser $user): Builder
    {
        return $query->where('owner_id', $user->getAuthIdentifier());
    }

    /**
     * Get all users who are members of this assistant (team).
     * This uses the teams feature from Spatie Permission.
     */
    public function members(): BelongsToMany
    {
        return $this
            ->belongsToMany(
                config('auth.providers.users.model'),
                'model_has_roles',
                config('permission.column_names.model_morph_key'),
                config('permission.column_names.team_foreign_key'),
            )
            ->withPivot('role_id')
            ->wherePivot('role_id', '!=', null);
    }

    /**
     * This assistant's own override of a cascaded preference (see settings()): a sparse map in `options`,
     * deep-merged onto what the caller already resolved for the levels below (the user's default, the
     * app-wide setting, config()). A blank override inherits $default entirely; see cascade_merge().
     */
    public function option(string $key, mixed $default = null): mixed
    {
        return cascade_merge($default, data_get($this->options, $key));
    }

    /**
     * Domains whose pages this assistant may always fetch in the chat, subdomains included,
     * on top of those the person links to. None for a new assistant.
     *
     * @return list<string>
     */
    public function webFetchDomains(): array
    {
        return array_values(array_filter((array) $this->option('ai.web_fetch_domains', []), 'filled'));
    }

    /** Mail accounts shared with this assistant — see AssistantMailAccount::forContext(). */
    public function mailAccounts(): BelongsToMany
    {
        return $this->belongsToMany(AssistantMailAccount::class)->withTimestamps();
    }

    /** Skills this assistant owns — see AssistantSkill::forContext() for who a skill actually applies to. */
    public function skills(): HasMany
    {
        return $this->hasMany(AssistantSkill::class, 'owner_assistant_id');
    }

    /** What the assistant does: its roles give it their skills (its own ones aside, see skills()) and tools. */
    /**
     * The kinds of background work its owner defined (build, scripts, writing…), each with when to use it;
     * each may have its own model row (see ResolveAiModel::task()) and its own instructions for its tasks.
     *
     * @return array<string, array{name: string, description: string, instructions: string}> by key
     */
    public function experts(): array
    {
        return collect((array) $this->option('ai.experts', []))
            ->filter(fn ($expert): bool => is_array($expert) && filled($expert['name'] ?? null))
            ->mapWithKeys(fn (array $expert): array => [($expert['key'] ?? null) ?: \Illuminate\Support\Str::slug($expert['name']) => [
                'name' => (string) $expert['name'],
                'description' => (string) ($expert['description'] ?? ''),
                'instructions' => trim((string) ($expert['instructions'] ?? '')),
            ]])
            ->all();
    }

    /** The background tasks it handed to itself (see StartTask). */
    public function tasks(): HasMany
    {
        return $this->hasMany(AssistantTask::class);
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(AssistantRole::class)->withTimestamps();
    }

    /**
     * The MCP tools of a server the assistant may use: those of its roles, and the "always" ones.
     *
     * @return Collection<int, McpTool>
     */
    public function mcpTools(string $server = McpTool::OPENSIM): Collection
    {
        return McpTool::query()
            ->where('server', $server)
            ->where(fn (Builder $query) => $query
                ->where('always', true)
                ->orWhereHas('roles.assistants', fn (Builder $assistants) => $assistants->whereKey($this->getKey())))
            ->orderBy('name')
            ->get();
    }

    /** Memories this assistant owns — see AssistantMemory::forContext() for who a memory actually applies to. */
    public function memories(): HasMany
    {
        return $this->hasMany(AssistantMemory::class, 'owner_assistant_id');
    }

    /** This assistant's OpenSim avatars. */
    public function avatars(): HasMany
    {
        return $this->hasMany(AssistantAvatar::class);
    }

    /** External MCP servers whose tools the assistant uses. */
    public function mcpServers(): HasMany
    {
        return $this->hasMany(AssistantMcpServer::class);
    }

    /**
     * The URL an AI client connects to: built on the tenant's slug when there is a tenant, on
     * this Assistant's own slug otherwise.
     */
    public function oauthUrl(): string
    {
        return url('/mcp/'.$this->urlSlug().'/personal-assistant');
    }

    private function urlSlug(): string
    {
        $tenant = $this->tenant();

        if (! $tenant) {
            return $this->slug;
        }

        $slugAttribute = config('assistant-mcp-engine.tenant_slug_attribute', 'slug');

        return $tenant->{$slugAttribute} ?? $this->slug;
    }

    /**
     * The steps to connect each client, tested against each one. ConnectClientWidget's Blade view renders
     * links from it, and help() turns it into plain text for the Help MCP tool.
     *
     * @return array<int, array{client: string, url: string, steps: string}>
     */
    public static function connectClients(): array
    {
        return [
            [
                'client' => 'Claude.ai',
                'url' => 'https://claude.ai/new#settings/customize-connectors',
                'steps' => 'Settings > Connectors > Add > Add Custom connector',
            ],
            [
                // Renamed from "Le Chat" to "Vibe" (2026) — someone asking about this may say
                // any of the three names, so all are spelled out rather than just the current
                // one, on top of the "Mistral" AI-provider-vs-client-app ambiguity already
                // handled below.
                'client' => 'Vibe (Mistral client, formerly Le Chat)',
                'url' => 'https://chat.mistral.ai/connections',
                'steps' => 'Context > Connectors > "+ Add connector"',
            ],
            [
                'client' => 'ChatGPT',
                'url' => 'https://chatgpt.com/plugins',
                'note' => __('assistants.instructions.clients.chatgpt.note'),
                'steps' => 'Settings > Plugins > "+"',
            ],
        ];
    }

    /**
     * The Assistant behind a panel tenant: the tenant itself when it is an Assistant, else what
     * the relation named in config('assistant-mcp-engine.tenant_assistant_relation') returns on
     * it. Null when there is none.
     */
    public static function resolveFromTenant(mixed $tenant): ?self
    {
        if ($tenant instanceof self) {
            return $tenant;
        }

        if ($tenant === null) {
            return null;
        }

        $relation = config('assistant-mcp-engine.tenant_assistant_relation');
        if (! $relation || ! method_exists($tenant, $relation)) {
            return null;
        }

        $resolved = $tenant->{$relation};

        return $resolved instanceof self ? $resolved : null;
    }

    /**
     * The Assistant owned by $user (owner_id), created on first access.
     */
    public static function forUser(?AssistantUser $user): ?self
    {
        if (! $user) {
            return null;
        }

        return static::firstOrCreate(
            ['owner_id' => $user->getAuthIdentifier()],
            ['name' => method_exists($user, 'getAttribute') ? ($user->getAttribute('name') ?? 'Assistant') : 'Assistant'],
        );
    }

    /**
     * The current Assistant, as config('assistant-mcp-engine.resolve_assistant_by') says:
     * - 'tenant' (default): the Assistant behind the current panel tenant, see resolveFromTenant()
     * - 'user': the signed-in user's own Assistant, whichever tenant is open, see forUser()
     */
    public static function current(?AssistantUser $user = null): ?self
    {
        return match (config('assistant-mcp-engine.resolve_assistant_by', 'tenant')) {
            'user' => static::forUser($user ?? auth()->user()),
            default => static::resolveFromTenant(Filament::getTenant()),
        };
    }

    /**
     * The host's tenant record this Assistant belongs to, the inverse of resolveFromTenant().
     * Null when this Assistant is the tenant or no tenant_model is configured.
     */
    public function tenant(): ?Model
    {
        $tenantModelClass = config('assistant-mcp-engine.tenant_model');
        $relation = config('assistant-mcp-engine.tenant_assistant_relation');

        if (! $tenantModelClass || ! $relation) {
            return null;
        }

        $foreignKey = (new $tenantModelClass)->{$relation}()->getForeignKeyName();

        return $tenantModelClass::find($this->{$foreignKey});
    }

    /** This assistant's connection info, whichever channel asks (the MCP Help tool, the in-app chat). */
    public function help(): string
    {
        return "Connecting an AI client: paste this assistant's own server URL, "
            ."{$this->oauthUrl()}, into any OAuth-capable client — dynamic registration and the "
            .'consent screen handle the rest. A client without OAuth support needs the '
            .'mcp-remote bridge config instead, also on the Profile page. The user might refer to '
            .'this with different names, like a connector, a plugin, an extension, an MCP server... '
            .'treat "add a plugin/connector/extension for X" as the same request as '
            .'"connect an AI client" regardless of which word someone actually uses.'
            ."\n\n"
            .collect(self::connectClients())
                ->map(fn (array $client): string => "- {$client['client']} ({$client['url']}): {$client['steps']}")
                ->implode("\n");
    }
}
