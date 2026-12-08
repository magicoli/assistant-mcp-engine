<?php

namespace Magicoli\AssistantMcpEngine\Ai\Tools;

use Laravel\Ai\Tools\McpTool;
use Laravel\Ai\Tools\Request;
use Magicoli\AssistantMcpEngine\Ai\InWorld\TurnClock;

/**
 * A connector tool of an avatar. laravel/ai's McpTool gives every MCP tool the same fixed prefix;
 * this one carries the connector's own name, or a per-avatar prefix and the avatar's label when an
 * assistant has several avatars, so each tool says which avatar it drives.
 *
 * During an in-world turn, once its time for tools is over (TurnClock), a call is refused and the
 * model is told to answer now.
 */
class AvatarTool extends McpTool
{
    public function __construct(object $tool, protected string $prefix = '', protected ?string $avatarLabel = null)
    {
        parent::__construct($tool);
    }

    public function name(): string
    {
        return $this->prefix.$this->tool->name;
    }

    public function description(): string
    {
        $description = parent::description();

        return $this->avatarLabel ? "[{$this->avatarLabel}] {$description}" : $description;
    }

    public function handle(Request $request): string
    {
        if (app()->bound(TurnClock::class) && app(TurnClock::class)->toolsClosed()) {
            return config('prompts.in_world_tools_closed');
        }

        return parent::handle($request);
    }
}
