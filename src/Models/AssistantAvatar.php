<?php

namespace Magicoli\AssistantMcpEngine\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Mcp\Client;
use Laravel\Mcp\Facades\Mcp;
use Magicoli\AssistantMcpEngine\Database\Factories\AssistantAvatarFactory;

/**
 * An OpenSim avatar of an Assistant: its grid login, the connector that keeps it connected, and how
 * it shows and behaves in-world.
 */
class AssistantAvatar extends Model
{
    /** Marks a connector's own token: it reaches the messages route of its avatar, nothing else. */
    public const CONNECTOR_ABILITY = 'avatar-connector';

    /** @use HasFactory<AssistantAvatarFactory> */
    use HasFactory;

    protected $fillable = ['assistant_id', 'login_uri', 'first_name', 'last_name', 'password', 'start_location',
        'connector_url', 'connector_token', 'tool_role', 'extra_tools', 'group_tag', 'hover_text',
        'wake_on_first_name', 'follow_up_seconds', 'spending_cap', 'enabled'];

    protected $hidden = ['password', 'connector_token'];

    protected static function newFactory(): AssistantAvatarFactory
    {
        return AssistantAvatarFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'encrypted',
            'connector_token' => 'encrypted',
            'extra_tools' => 'array',
            'wake_on_first_name' => 'boolean',
            'follow_up_seconds' => 'integer',
            'spending_cap' => 'decimal:2',
            'enabled' => 'boolean',
        ];
    }

    public function assistant(): BelongsTo
    {
        return $this->belongsTo(Assistant::class);
    }

    /** The stored in-world conversations, one per connector conversation key. */
    public function conversations(): HasMany
    {
        return $this->hasMany(AssistantAvatarConversation::class);
    }

    /**
     * The Sanctum ability a connector token needs to post this avatar's messages. A connector token
     * carries only this one and CONNECTOR_ABILITY, which the MCP server refuses.
     */
    public function connectorAbility(): string
    {
        return "avatar:{$this->getKey()}";
    }

    /**
     * Whether a request comes from this avatar's own connector: the avatar is enabled and the request's
     * token carries this avatar's ability, from a user who may use the assistant.
     */
    public function acceptsConnector(mixed $user, Assistant $assistant): bool
    {
        $token = $user?->currentAccessToken();

        return $this->enabled
            && $token !== null
            && in_array($this->connectorAbility(), (array) ($token->abilities ?? []), true)
            && ($assistant->isOwnedBy($user) || $user->canAccessTenant($assistant));
    }

    /**
     * What the connector needs to log the avatar in and behave as set here.
     *
     * @return array<string, mixed>
     */
    public function connection(): array
    {
        return [
            'login_uri' => $this->login_uri,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'password' => $this->password,
            'start_location' => $this->start_location,
            'group_tag' => $this->group_tag,
            'hover_text' => $this->hover_text,
            'wake_on_first_name' => $this->wake_on_first_name,
            'follow_up_seconds' => $this->follow_up_seconds,
        ];
    }

    /** "First Last", the avatar's name in-world. */
    protected function fullName(): Attribute
    {
        return Attribute::get(fn (): string => trim("{$this->first_name} {$this->last_name}"));
    }

    /** "First Last @ host:port", telling apart the same character on several grids. */
    protected function label(): Attribute
    {
        return Attribute::get(function (): string {
            $grid = parse_url($this->login_uri, PHP_URL_HOST) ?: $this->login_uri;
            $port = parse_url($this->login_uri, PHP_URL_PORT);

            return "{$this->full_name} @ {$grid}".($port ? ":{$port}" : '');
        });
    }

    /**
     * The connector tool names this avatar offers the agent: the ones always offered, its role's,
     * and its own extra tools.
     *
     * @return array<int, string>
     */
    public function toolNames(): array
    {
        return collect(config('assistant-mcp-engine.avatar_tools.always', []))
            ->merge(config("assistant-mcp-engine.avatar_tools.roles.{$this->tool_role}", []))
            ->merge($this->extra_tools ?? [])
            ->filter(fn (mixed $name): bool => is_string($name) && filled($name))
            ->unique()
            ->values()
            ->all();
    }

    /** Starts the avatar's tool names when its assistant has several avatars. */
    public function toolPrefix(): string
    {
        return "avatar{$this->getKey()}_";
    }

    /**
     * The MCP client of the avatar's connector. Registered by name, so a serialized tool carries the
     * name only, never the token, and rebuilt on each call, so a settings change applies at once.
     */
    public function mcpClient(): Client
    {
        $name = "assistant-avatar-{$this->getKey()}";
        $url = $this->connector_url;
        $token = $this->connector_token;

        Mcp::registerClient($name, function () use ($url, $token): Client {
            // A teleport or a walk can take a while to answer.
            $client = Client::web($url)->withTimeout(60);

            return filled($token) ? $client->withToken($token) : $client;
        });

        return Mcp::client($name);
    }
}
