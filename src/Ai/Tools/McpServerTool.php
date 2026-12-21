<?php

namespace Magicoli\AssistantMcpEngine\Ai\Tools;

use Laravel\Ai\Tools\McpTool;
use Laravel\Ai\Tools\Request;
use Magicoli\AssistantMcpEngine\Ai\InWorld\TurnClock;
use Magicoli\AssistantMcpEngine\Support\Ai\AssistantImages;

/**
 * A tool of an MCP server the assistant uses. laravel/ai's McpTool gives every MCP tool the same
 * fixed prefix; this one carries the prefix of its own server.
 *
 * During an in-world turn, once its time for tools is over (TurnClock), a call is refused and the
 * model is told to answer now.
 *
 * An image in its result is kept and named by a marker, and reaches the model as an image (see
 * AssistantImages and ShowToolImages), not as base64 text.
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

    protected function convertResult(object $result): string
    {
        $images = collect($result->content ?? [])->filter(fn (array $item): bool => ($item['type'] ?? null) === 'image');

        if (($result->isError ?? false) === true || $images->isEmpty()) {
            return parent::convertResult($result);
        }

        $markers = $images->take(AssistantImages::MAX_AT_ONCE)
            ->map(fn (array $item): string => app(AssistantImages::class)->keepFromTool((string) ($item['data'] ?? ''), (string) ($item['mimeType'] ?? ''))
                ?? (string) config('prompts.tool_image_unreadable'));

        return trim($this->text($result)."\n".$markers->implode("\n"));
    }
}
