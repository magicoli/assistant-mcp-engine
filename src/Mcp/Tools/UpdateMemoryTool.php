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
#[Description('Add or correct one line of a memory card, read first with get_memory; every other line is kept. Never save anything embarrassing, sensitive or overly personal.')]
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

        // This memory is shown to the person it is about: only they add to it, by talking in-world.
        if ($memory->person_id !== null && (filled($request->string('insert_text')->value()) || filled($request->string('new_str')->value()))) {
            return Response::error("This memory holds what {$memory->name} told you themselves, and comes back when they talk to you. Keep what others say about them, or what you think of them, in a memory of your own (create_memory). A wrong line can be removed here (old_str, empty new_str).");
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
                ->description('A new line to add, e.g. "- Likes jazz": one fact, no prose. Every existing line is kept.'),
            'insert_line' => $schema->integer()
                ->description('Add insert_text after this line number from get_memory (0 = at the top). Omit to add at the end.'),
            'old_str' => $schema->string()
                ->description('Exact text of the one line (or part of it) to correct, copied from get_memory. Never several lines.'),
            'new_str' => $schema->string()
                ->description('What replaces old_str. Empty removes that line.'),
            'name' => $schema->string()->description('The card\'s own name, like category, description and is_active'),
            'category' => $schema->string()
                ->enum(['user', 'topics', 'projects', 'people']),
            'description' => $schema->string()
                ->description('Short — tells the model when this memory is relevant, always shown.'),
            'is_active' => $schema->boolean(),
        ];
    }
}
