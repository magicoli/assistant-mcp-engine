<?php

namespace Magicoli\AssistantMcpEngine\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Filament\Facades\Filament;
use Filament\Models\Contracts\HasAvatar;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Database\Factories\AssistantFactory;
use Magicoli\AssistantMcpEngine\Models\Concerns\HasAvatarMedia;
use Spatie\MediaLibrary\HasMedia;

#[Fillable(['name', 'slug', 'owner_id', 'options'])]
class Assistant extends Model implements HasAvatar, HasMedia
{
    use HasAvatarMedia;

    /** @use HasFactory<AssistantFactory> */
    use HasFactory;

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
        ];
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
     * The user this Assistant belongs to. Distinct from membership (Spatie teams): everyone
     * with a role under an Assistant can work in it, only one person owns it.
     *
     * config('auth.providers.users.model'), not a hardcoded User class: the engine never owns
     * the consuming app's own User model — see AssistantUser's own docblock.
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
     * "Administrator" means exactly the owner today — the only privileged role that
     * exists yet (every other team member shares the same Spatie 'member' role, see
     * RegisterAssistant::handleRegistration()). Its own method, not an alias for
     * isOwnedBy(), so a future admin-role tier only has to change this definition —
     * every caller (AssistantSkill::canBeEditedBy(), SkillResource, the skill MCP tools) stays
     * correct without touching any of them.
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
     * This assistant's own override of a cascaded preference (see settings()) — a sparse map
     * in `options`, deep-merged onto whatever the caller already resolved for levels below it
     * (the user's own default, else the app-wide setting, else config()). A blank override
     * inherits $default entirely; see cascade_merge().
     */
    public function option(string $key, mixed $default = null): mixed
    {
        return cascade_merge($default, data_get($this->options, $key));
    }

    /** Skills this assistant owns — see AssistantSkill::forContext() for who a skill actually applies to. */
    public function skills(): HasMany
    {
        return $this->hasMany(AssistantSkill::class, 'owner_assistant_id');
    }

    /** Memories this assistant owns — see AssistantMemory::forContext() for who a memory actually applies to. */
    public function memories(): HasMany
    {
        return $this->hasMany(AssistantMemory::class, 'owner_assistant_id');
    }

    /** Same URL shape as EditAssistantProfile's own mcp_oauth_url field. */
    /**
     * The tenant's own slug when one is configured, not this Assistant's separately-generated
     * one - otherwise the same conceptual thing is reachable at two different, unrelated-looking
     * URLs (bokit-light's tenant at /app/mosaiques, its MCP server at /mcp/gites-mosaiques/...,
     * "gites-mosaiques" being the Assistant's own name-derived slug, not the property's).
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
     * Tested against each client directly — where to paste the URL differs. The one place these
     * steps are written down: ConnectClientWidget's own Blade view renders real links from it,
     * help() below turns it into plain text for the same content through the Help MCP tool.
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
     * The Assistant behind whatever a panel's own tenant model actually is.
     *
     * The generic case (no config('assistant-mcp-engine.tenant_assistant_relation')) is a panel
     * tenanted by Assistant itself, matching this engine's own tenancy - Filament::getTenant()
     * already IS the Assistant, nothing to resolve. A host with its own, different tenant model
     * (bokit-light's Property, say, with one optional Assistant per property) sets that config
     * to the relation/accessor name on ITS tenant that reaches the Assistant ('assistant', for a
     * plain hasOne) - this calls it and returns whatever comes back, or null if it isn't an
     * Assistant (no relation configured, tenant has none yet, wrong return type, etc.).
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
     * The one Assistant belonging to $user (owner_id), created on first access - not every
     * consumer needs a tenant model of its own between the user and their Assistant (see
     * config('assistant-mcp-engine.resolve_assistant_by')); this is that direct path.
     */
    public static function forUser(?AssistantUser $user): ?self
    {
        if (! $user) {
            return null;
        }

        $existing = static::where('owner_id', $user->getAuthIdentifier())->first();

        if ($existing) {
            return $existing;
        }

        // Not firstOrCreate()/create(): the #[Fillable(...)] attribute this class declares its
        // mass-assignable fields with isn't read by every Laravel version (confirmed live on at
        // least one - Attribute-based fillable is newer than the mass-assignment check itself),
        // so create() can throw MassAssignmentException even for fields the attribute lists.
        // Setting attributes directly and saving sidesteps guarding entirely, the same way this
        // engine's own migrations already had to for the same reason.
        $assistant = new self;
        $assistant->owner_id = $user->getAuthIdentifier();
        $assistant->name = method_exists($user, 'getAttribute') ? ($user->getAttribute('name') ?? 'Assistant') : 'Assistant';
        $assistant->save();

        return $assistant;
    }

    /**
     * The single entry point AssistantWidget/ToolsWidget/EditAssistantProfile use - which of the
     * two resolution strategies actually applies is a host-wide setting
     * (config('assistant-mcp-engine.resolve_assistant_by')), not something each call site
     * decides for itself:
     * - 'tenant' (the default - a panel tenanted by Assistant itself, or by a host model with
     *   its own tenant_assistant_relation to one) resolves through resolveFromTenant().
     * - 'user' resolves through forUser() instead, entirely independent of whatever tenant/panel
     *   is currently active - the common case for a host whose users each manage several of its
     *   own tenants (bokit-light's properties) and want one Assistant covering all of them,
     *   rather than one per tenant.
     */
    public static function current(?AssistantUser $user = null): ?self
    {
        return match (config('assistant-mcp-engine.resolve_assistant_by', 'tenant')) {
            'user' => static::forUser($user ?? auth()->user()),
            default => static::resolveFromTenant(Filament::getTenant()),
        };
    }

    /**
     * The inverse of resolveFromTenant(): the host's own tenant record this Assistant belongs
     * to, or null in the generic case (this Assistant IS the tenant, or the host never
     * configured tenant_model at all). Derives the foreign key from the SAME
     * tenant_assistant_relation the forward direction already uses, rather than a second config
     * key to keep in sync with it - $tenantModel->{$relation}() is the hasOne Assistant::
     * resolveFromTenant() calls, and a hasOne's own foreign key is exactly the column this
     * Assistant stores the tenant's id under.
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

    /**
     * This assistant's own connection info, not a UI widget's or a Module's: it's a fact about
     * the Assistant regardless of which channel asks (an external AI client via the MCP Help
     * tool, or the in-app chat) — see twt-29.
     */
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
