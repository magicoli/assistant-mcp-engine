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

#[Name('update_memory')]
#[Title('Update Memory')]
#[Description("Update an existing memory's name, category, description, content, or active state. Only fields actually provided are changed. This is how you consolidate: a new detail about a subject that already has a memory (check the list in your instructions) always goes here — even a completely unrelated kind of fact about the same subject — never a narrower new one with create_memory. Content is a markdown bullet list, one short fact or rule per line, same format as Claude's own memory — when adding a detail, keep the existing bullets and add the new one as another line, don't turn any of it into a paragraph, and don't explain why any of it is being remembered (the description field already covers that). Don't save anything embarrassing, sensitive, or overly personal that merely came up in conversation — only what's clearly useful to remember for next time.")]
class UpdateMemoryTool extends Tool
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

        // resolveMemory() (via forContext()) only proves this memory is visible to
        // $user — deliberately true for every member of an assistant that owns it.
        // Editing needs the separate, narrower canBeEditedBy() check: a plain member
        // can see a shared assistant-owned memory but must not be able to rewrite it.
        if (! $memory->canBeEditedBy($this->user)) {
            return Response::error('You are not authorized to edit this memory.');
        }

        $memory->fill(array_filter([
            'name' => $request->string('name')->value() ?: null,
            'category' => $request->string('category')->value() ?: null,
            'description' => $request->string('description')->value() ?: null,
            'content' => $request->string('content')->value() ?: null,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : null,
        ], fn (mixed $value): bool => $value !== null));

        $memory->save();

        return Response::json([
            'id' => $memory->id,
            'category' => $memory->category,
            'name' => $memory->name,
            'description' => $memory->description,
            'content' => $memory->content,
            'is_active' => $memory->is_active,
        ]);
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
            'name' => $schema->string(),
            'category' => $schema->string()
                ->enum(['user', 'topics', 'projects', 'people']),
            'description' => $schema->string()
                ->description('Short — tells the model when this memory is relevant, always shown.'),
            'content' => $schema->string()
                ->description('The full, replacement markdown bullet list (not just the new line) — one short fact or rule per line ("- ..."), fetched only once this memory is relevant. Not prose, not paragraphs.'),
            'is_active' => $schema->boolean(),
        ];
    }
}
