<?php

namespace Magicoli\AssistantMcpEngine\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Mcp\Client;
use Laravel\Mcp\Facades\Mcp;

/**
 * An external MCP server whose tools an assistant uses, each named after the server. It signs in with
 * its token, or with the assistant's Nextcloud account when set to.
 */
class AssistantMcpServer extends Model
{
    protected $fillable = ['assistant_id', 'name', 'url', 'token', 'nextcloud_account', 'enabled'];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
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
        $token = $this->token;
        $account = $this->nextcloud_account
            ? base64_encode("{$this->assistant?->nextcloud_login}:{$this->assistant?->nextcloud_password}")
            : null;

        Mcp::registerClient($name, function () use ($url, $token, $account): Client {
            $client = Client::web($url)->withTimeout(60);

            return match (true) {
                filled($account) => $client->withHeaders(['Authorization' => "Basic {$account}"]),
                filled($token) => $client->withToken($token),
                default => $client,
            };
        });

        return Mcp::client($name);
    }
}
