<?php

namespace Magicoli\AssistantMcpEngine\Ai\Tools;

use Laravel\Mcp\Client\Exceptions\ClientException;
use Laravel\Mcp\Client\Primitives\Tool;
use Laravel\Mcp\Client\Schema\ToolResult;
use Laravel\Mcp\WebClient;

/** The MCP client of an avatar's connector: a tool call may carry request metadata. */
class ConnectorClient extends WebClient
{
    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $meta
     */
    public function callToolWithMeta(Tool $tool, array $arguments, array $meta): ToolResult
    {
        if (! $this->allowsTool($tool->name)) {
            throw new ClientException("MCP tool [{$tool->name}] is not allowed on this client.");
        }

        return (new CallToolWithMeta($tool->name, $arguments, $meta, $tool->mirroredParameters()))->handle($this->protocol);
    }
}
