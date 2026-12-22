<?php

namespace Magicoli\AssistantMcpEngine\Ai\Tools;

use Illuminate\Support\Facades\Log;
use Laravel\Mcp\Client\Primitives\Tool;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantMcpServer;
use Throwable;

/**
 * The tools of an assistant's enabled external MCP servers. A server that does not answer, or has
 * nothing to sign in with, only takes its own tools away, never the conversation.
 */
class McpServerTools
{
    /**
     * @return array<int, McpServerTool>
     */
    public static function for(?Assistant $assistant): array
    {
        if (! $assistant) {
            return [];
        }

        return $assistant->mcpServers()->where('enabled', true)->orderBy('id')->get()
            ->flatMap(fn (AssistantMcpServer $server): array => static::forServer($server))
            ->all();
    }

    /**
     * @return array<int, McpServerTool>
     */
    public static function forServer(AssistantMcpServer $server): array
    {
        if (! $server->canSignIn()) {
            return [];
        }

        try {
            $tools = $server->mcpClient()->tools();
        } catch (Throwable $exception) {
            Log::warning("MCP server {$server->getKey()}: unreachable, its tools are left out.", [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            return [];
        }

        return $tools
            ->map(fn (Tool $tool): McpServerTool => new McpServerTool($tool, $server->toolPrefix()))
            ->values()
            ->all();
    }
}
