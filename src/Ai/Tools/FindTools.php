<?php

namespace Magicoli\AssistantMcpEngine\Ai\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * For a provider without its own tool search: finds the tools that wait behind it, by words of their
 * name or description, and gives their input schema, for call_tool.
 */
class FindTools implements Tool
{
    public const MAX_RESULTS = 8;

    /**
     * @param  list<McpServerTool>  $tools
     */
    public function __construct(protected array $tools) {}

    public function name(): string
    {
        return 'find_tools';
    }

    public function description(): Stringable|string
    {
        return strtr((string) config('prompts.find_tools'), [':count' => count($this->tools)]);
    }

    public function schema(JsonSchema $schema): array
    {
        return ['query' => $schema->string()->description('Words of what you need to do, or part of a tool name.')->required()];
    }

    public function handle(Request $request): Stringable|string
    {
        $words = collect(preg_split('/[^\pL\pN]+/u', mb_strtolower($request->string('query')), -1, PREG_SPLIT_NO_EMPTY));

        $found = collect($this->tools)
            ->map(function (McpServerTool $tool) use ($words): array {
                $name = mb_strtolower($tool->name());
                $text = $name.' '.mb_strtolower((string) $tool->description());

                return [$tool, $words->sum(fn (string $word): int => (str_contains($name, $word) ? 3 : 0) + (str_contains($text, $word) ? 1 : 0))];
            })
            ->filter(fn (array $pair): bool => $pair[1] > 0)
            ->sortByDesc(fn (array $pair): int => $pair[1])
            ->take(self::MAX_RESULTS)
            ->map(fn (array $pair): array => [
                'name' => $pair[0]->name(),
                'description' => (string) $pair[0]->description(),
                'input_schema' => $pair[0]->inputSchema(),
            ])
            ->values();

        return $found->isEmpty()
            ? 'No tool matches. Try other words, or a part of a tool name.'
            : json_encode($found->all(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
