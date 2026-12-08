<?php

namespace Magicoli\AssistantMcpEngine\Mcp\Tools;

use Magicoli\AssistantMcpEngine\Mcp\Concerns\HasToolAvailability;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Collection;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Primitive;
use Laravel\Mcp\Server\Tool;

#[Name('server_info')]
#[Title('Server Info')]
#[Description('Get information about this Personal Assistant MCP server, including available tools, version, and capabilities. Call this first to understand what this server can do.')]
class ServerInfoTool extends Tool
{
    use HasToolAvailability;

    public function __construct(public ?Server $server = null)
    {
        //
    }

    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response
    {
        // What the server itself lists for this client (eligible primitives only), described
        // the way tools/list describes them rather than as raw objects.
        $context = $this->server?->createContext();
        $describe = fn (Collection $primitives): array => $primitives
            ->map(fn (Primitive $primitive): array => [
                'name' => $primitive->name(),
                'title' => $primitive->title(),
                'description' => $primitive->description(),
            ])
            ->values()
            ->all();

        $capabilities = $context ? [
            'tools' => $describe($context->tools()),
            'resources' => $describe($context->resources()),
            'prompts' => $describe($context->prompts()),
        ] : [];

        $instructions = $this->server ? $this->server->getInstructions() : '';

        return Response::json([
            'name' => 'Personal Assistant MCP',
            'version' => config('app.version'),
            'description' => 'A Laravel-based MCP server for managing personal assistants, tasks, and AI workflows.',

            'capabilities' => $capabilities,

            'authentication' => [
                'type' => 'bearer_token',
                'header' => 'Authorization',
                'format' => 'Bearer {token}',
                'scope' => 'Personal Assistant API',
            ],

            'environment' => [
                'app_url' => config('app.url'),
                'laravel_version' => app()->version(),
                'php_version' => PHP_VERSION,
                'timezone' => config('app.timezone'),
                'server_time' => now()->toIso8601String(),
            ],

            'instructions' => $instructions,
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
