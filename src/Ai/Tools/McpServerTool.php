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
 * AssistantImages and ShowToolImages), not as base64 text. A result longer than MAX_RESULT_CHARACTERS
 * is not passed on: the model is told so instead.
 */
class McpServerTool extends McpTool
{
    /** The longest result passed on to the model: a file's whole content as base64 would fill its context. */
    public const MAX_RESULT_CHARACTERS = 50_000;

    public function __construct(object $tool, protected string $prefix = '')
    {
        parent::__construct($tool);
    }

    public function name(): string
    {
        return $this->prefix.$this->tool->name;
    }

    /**
     * The tool's input schema as its server gives it, for find_tools.
     *
     * @return array<string, mixed>
     */
    public function inputSchema(): array
    {
        return (array) ($this->tool->inputSchema ?? []);
    }

    /** The tool's own name on its server, without the prefix. */
    public function connectorName(): string
    {
        return $this->tool->name;
    }

    public function handle(Request $request): string
    {
        if (app()->bound(TurnClock::class) && app(TurnClock::class)->toolsClosed()) {
            return config('prompts.in_world_tools_closed');
        }

        return $this->convertResult($this->callTool($request->all()));
    }

    /**
     * Calls the tool on its server.
     *
     * @param  array<string, mixed>  $arguments
     */
    protected function callTool(array $arguments): object
    {
        return $this->tool->call($arguments);
    }

    protected function convertResult(object $result): string
    {
        $text = $this->convertResultContent($result);
        $characters = mb_strlen($text);

        return $characters > self::MAX_RESULT_CHARACTERS ? self::tooLarge($characters) : $text;
    }

    /** What the model is told instead of a result of $characters characters. */
    public static function tooLarge(int $characters): string
    {
        return strtr(config('prompts.tool_result_too_large'), [':characters' => $characters, ':max' => self::MAX_RESULT_CHARACTERS]);
    }

    private function convertResultContent(object $result): string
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
