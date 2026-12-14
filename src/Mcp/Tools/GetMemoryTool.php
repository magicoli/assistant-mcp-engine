<?php

namespace Magicoli\AssistantMcpEngine\Mcp\Tools;

use Magicoli\AssistantMcpEngine\Mcp\Concerns\HasToolAvailability;
use Magicoli\AssistantMcpEngine\Mcp\Concerns\ResolvesMemory;
use Magicoli\AssistantMcpEngine\Mcp\ToolGroup;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantMemory;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;

#[Name('get_memory')]
#[Title('Get Memory')]
#[Description('Read the full content of one memory listed in your own instructions, by id: call it once a memory turns out to be relevant, and always before changing it with update_memory. `lines` numbers each line for update_memory\'s insert_line.')]
class GetMemoryTool extends Tool
{
    use HasToolAvailability;
    use ResolvesMemory;

    public function __construct(public ?AssistantUser $user = null, public ?Assistant $assistant = null)
    {
        $this->depends(
            fn (): bool => $this->user && AssistantMemory::forContext($this->user, $this->assistant)->isNotEmpty(),
            __('tools.groups.memory.unavailable_reason'),
        );
    }

    public function group(): ToolGroup
    {
        return ToolGroup::Memory;
    }

    public function handle(Request $request): Response
    {
        $memory = $this->resolveMemory($request);

        if (! $memory) {
            return Response::error("No memory with id {$request->integer('memory_id')}.");
        }

        return Response::json(static::present($memory));
    }

    /**
     * The memory as get_memory and update_memory return it.
     *
     * @return array{id: int, category: string, name: string, description: string, is_active: bool, lines: array<int, string>}
     */
    public static function present(AssistantMemory $memory): array
    {
        $lines = filled($memory->content) ? explode("\n", $memory->content) : [];

        return [
            'id' => $memory->id,
            'category' => $memory->category,
            'name' => $memory->name,
            'description' => $memory->description,
            'is_active' => $memory->is_active,
            'lines' => $lines === [] ? [] : array_combine(range(1, count($lines)), $lines),
        ];
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'memory_id' => $schema->integer()
                ->description('id of one of the memories listed in your instructions')
                ->required(),
        ];
    }
}
