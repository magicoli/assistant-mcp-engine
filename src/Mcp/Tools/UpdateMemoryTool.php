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
use InvalidArgumentException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;

/**
 * Edits follow Anthropic's memory tool: str_replace and insert, one line at a time. There is
 * deliberately no way to send a whole new content: a model that sends only its new line
 * would wipe everything else.
 */
#[Name('update_memory')]
#[Title('Update Memory')]
#[Description("Change one existing memory card, one line at a time. First read it with get_memory. Every existing line is kept unless you change that very line. To ADD a fact: insert_text with one new line (\"- ...\"); it goes at the end, or after line insert_line (0 = top). To CORRECT a fact: old_str with the exact text of that one line (or part of it) and new_str with its replacement; an empty new_str removes that line. One fact per line, no prose. A new detail about a subject that already has a card always goes here, never in a new card. Note the places you visited with the person. name, category, description and is_active change the card's own fields. Don't save anything embarrassing, sensitive, or overly personal that merely came up in conversation.")]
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

        if ($request->has('content')) {
            return Response::error('update_memory never replaces the whole content. Read the card with get_memory, then add a line with insert_text or change one line with old_str/new_str.');
        }

        try {
            if ($request->has('old_str')) {
                $memory->replaceText($request->string('old_str')->value(), $request->string('new_str')->value());
            }

            if ($request->has('insert_text')) {
                $memory->insertText(
                    $request->string('insert_text')->value(),
                    $request->has('insert_line') ? $request->integer('insert_line') : null,
                );
            }
        } catch (InvalidArgumentException $exception) {
            return Response::error($exception->getMessage());
        }

        $memory->fill(array_filter([
            'name' => $request->string('name')->value() ?: null,
            'category' => $request->string('category')->value() ?: null,
            'description' => $request->string('description')->value() ?: null,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : null,
        ], fn (mixed $value): bool => $value !== null));

        if (! $memory->isDirty()) {
            return Response::error('Nothing to change: give insert_text, old_str/new_str, or a field to update.');
        }

        $memory->save();

        return Response::json(GetMemoryTool::present($memory));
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
            'insert_text' => $schema->string()
                ->description('A new line to add, e.g. "- Likes jazz". Every existing line is kept.'),
            'insert_line' => $schema->integer()
                ->description('Add insert_text after this line number from get_memory (0 = at the top). Omit to add at the end.'),
            'old_str' => $schema->string()
                ->description('Exact text of the one line (or part of it) to correct, copied from get_memory. Never several lines.'),
            'new_str' => $schema->string()
                ->description('What replaces old_str. Empty removes that line.'),
            'name' => $schema->string(),
            'category' => $schema->string()
                ->enum(['user', 'topics', 'projects', 'people']),
            'description' => $schema->string()
                ->description('Short — tells the model when this memory is relevant, always shown.'),
            'is_active' => $schema->boolean(),
        ];
    }
}
