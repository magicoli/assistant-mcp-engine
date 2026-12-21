<?php

namespace Magicoli\AssistantMcpEngine\Ai\Tools;

use Laravel\Ai\Tools\McpTool;
use Laravel\Ai\Tools\Request;
use Magicoli\AssistantMcpEngine\Ai\InWorld\TurnClock;

/**
 * A tool of an MCP server the assistant uses. laravel/ai's McpTool gives every MCP tool the same
 * fixed prefix; this one carries the prefix of its own server.
 *
 * During an in-world turn, once its time for tools is over (TurnClock), a call is refused and the
 * model is told to answer now.
 */
class McpServerTool extends McpTool
{
    public function __construct(object $tool, protected string $prefix = '')
    {
        parent::__construct($tool);
    }

    public function name(): string
    {
        return $this->prefix.$this->tool->name;
    }

    public function handle(Request $request): string
    {
        if (app()->bound(TurnClock::class) && app(TurnClock::class)->toolsClosed()) {
            return config('prompts.in_world_tools_closed');
        }

        return parent::handle($request);
    }
}
