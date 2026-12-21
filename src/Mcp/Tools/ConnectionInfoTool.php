<?php

namespace Magicoli\AssistantMcpEngine\Mcp\Tools;

use Magicoli\AssistantMcpEngine\Mcp\Concerns\HasToolAvailability;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get_connection_info')]
#[Title('Connection Info')]
#[Description('Get the steps to connect an AI client to this assistant\'s MCP server.')]
#[IsReadOnly]
class ConnectionInfoTool extends Tool
{
    use HasToolAvailability;

    public function __construct(public ?Assistant $assistant = null)
    {
        //
    }

    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response
    {
        return Response::json([
            'oauth_url' => $this->assistant?->oauthUrl(),
            'instructions' => $this->assistant ? $this->assistant->help() : null,
            'clients' => Assistant::connectClients(),
        ]);
    }

    /**
     * Get the tool's input schema.
     *
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
