<?php

namespace Magicoli\AssistantMcpEngine\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Mcp\Client;
use Laravel\Mcp\Facades\Mcp;

/**
 * An external MCP server whose tools an assistant uses, each named after the server.
 */
class AssistantMcpServer extends Model
{
    protected $fillable = ['assistant_id', 'name', 'url', 'token', 'enabled'];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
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

    /**
     * The MCP client of the server. Registered by name, so a serialized tool carries the name only,
     * never the token, and rebuilt on each call, so a settings change applies at once.
     */
    public function mcpClient(): Client
    {
        $name = "assistant-mcp-server-{$this->getKey()}";
        $url = $this->url;
        $token = $this->token;

        Mcp::registerClient($name, function () use ($url, $token): Client {
            $client = Client::web($url)->withTimeout(60);

            return filled($token) ? $client->withToken($token) : $client;
        });

        return Mcp::client($name);
    }
}
