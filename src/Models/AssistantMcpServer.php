<?php

namespace Magicoli\AssistantMcpEngine\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Laravel\Mcp\Client;
use Laravel\Mcp\Enums\ProtocolVersion;
use Laravel\Mcp\Facades\Mcp;
use Throwable;

/**
 * An external MCP server whose tools an assistant uses, each named after the server. It signs in with
 * its token (a bearer token, or "login:password" sent as HTTP Basic when token_type is 'basic'), or
 * with the assistant's Nextcloud account when set to.
 */
class AssistantMcpServer extends Model
{
    protected $fillable = ['assistant_id', 'name', 'url', 'token', 'token_type', 'timeout', 'nextcloud_account', 'enabled'];

    /** Seconds a tool call may take without a timeout of its own, and the longest one a row may set. */
    public const DEFAULT_TIMEOUT = 60;

    public const MAX_TIMEOUT = 1800;

    /** Tried in turn when a server refuses the newest handshake (see tools()). */
    private const OLDER_HANDSHAKES = [ProtocolVersion::V2025_11_25, ProtocolVersion::V2025_06_18, ProtocolVersion::V2025_03_26];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
            'timeout' => 'integer',
            'nextcloud_account' => 'boolean',
            'enabled' => 'boolean',
        ];
    }

    public function assistant(): BelongsTo
    {
        return $this->belongsTo(Assistant::class);
    }

    /** Starts the name of each of the server's tools. */
    public function toolPrefix(): string
    {
        return "{$this->name}_";
    }

    /** Whether the server has what it signs in with: the assistant's Nextcloud account, when set to. */
    public function canSignIn(): bool
    {
        return ! $this->nextcloud_account
            || (filled($this->assistant?->nextcloud_login) && filled($this->assistant?->nextcloud_password));
    }

    /**
     * The MCP client of the server. Registered by name, so a serialized tool carries the name only,
     * never the token, and rebuilt on each call, so a settings change applies at once.
     */
    public function mcpClient(): Client
    {
        $name = "assistant-mcp-server-{$this->getKey()}";
        $url = $this->url;
        $authorization = $this->authorization();
        $timeout = min(self::MAX_TIMEOUT, max(1, $this->timeout ?: self::DEFAULT_TIMEOUT));

        $pinned = ProtocolVersion::tryFrom((string) Cache::get($this->protocolKey()));

        Mcp::registerClient($name, function () use ($url, $authorization, $timeout, $pinned): Client {
            $client = Client::web($url)->withTimeout($timeout)->withProtocolVersion($pinned);

            return $authorization === null ? $client : $client->withHeaders(['Authorization' => $authorization]);
        });

        return Mcp::client($name);
    }

    /**
     * The server's tools. A server that refuses the newest handshake outright (as the Python MCP SDK does: HTTP
     * 400 under an id of its own, so the client never falls back) is asked again with the initialize
     * handshake of each older version, and the one it accepts is kept for its later calls.
     *
     * @return Collection<int, \Laravel\Mcp\Client\Primitives\Tool>
     */
    public function tools(): Collection
    {
        try {
            return collect($this->mcpClient()->tools());
        } catch (Throwable $exception) {
            foreach ([null, ...self::OLDER_HANDSHAKES] as $version) {
                Cache::put($this->protocolKey(), $version?->value, now()->addDay());

                try {
                    return collect($this->mcpClient()->tools());
                } catch (Throwable) {
                    continue;
                }
            }

            Cache::forget($this->protocolKey());

            throw $exception;
        }
    }

    /** Where the handshake a server accepted is kept (see tools()). */
    private function protocolKey(): string
    {
        return "assistant-mcp-server-{$this->getKey()}-protocol";
    }

    /** The Authorization header the server signs in with, or null when it needs none. */
    public function authorization(): ?string
    {
        $token = $this->token;

        return match (true) {
            (bool) $this->nextcloud_account => 'Basic '.base64_encode("{$this->assistant?->nextcloud_login}:{$this->assistant?->nextcloud_password}"),
            $this->token_type === 'basic' && filled($token) => 'Basic '.base64_encode($token),
            filled($token) => "Bearer {$token}",
            default => null,
        };
    }

    /** The scheme, host and port of the server's address, e.g. "https://wup.re". */
    public function origin(): string
    {
        $parts = parse_url((string) $this->url);

        return ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '').(isset($parts['port']) ? ":{$parts['port']}" : '');
    }
}
