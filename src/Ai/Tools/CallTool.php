<?php

namespace Magicoli\AssistantMcpEngine\Ai\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * For a provider without its own tool search: runs one of the tools that wait behind it, by name, with
 * the arguments find_tools showed the schema of. A loaded tool called this way runs too.
 */
class CallTool implements Tool
{
    /**
     * @param  list<McpServerTool>  $tools  The tools that wait behind the search.
     * @param  list<McpServerTool>  $loaded  The tools the model already has.
     */
    public function __construct(protected array $tools, protected array $loaded = []) {}

    public function name(): string
    {
        return 'call_tool';
    }

    public function description(): Stringable|string
    {
        return (string) config('prompts.call_tool');
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('The tool name, as find_tools gave it.')->required(),
            'arguments' => $schema->object()->description('The tool\'s arguments, as its input schema asks.'),
        ];
    }

    public function handle(Request $request): Stringable|string
    {
        $name = (string) $request->string('name');
        $tool = collect([...$this->tools, ...$this->loaded])->first(fn (McpServerTool $tool): bool => $tool->name() === $name);

        if (! $tool) {
            return "No tool named {$name} here: find it with find_tools first.";
        }

        $arguments = $request['arguments'] ?? [];

        return $tool->handle(new Request(is_array($arguments) ? $arguments : (json_decode((string) $arguments, true) ?: [])));
    }
}
