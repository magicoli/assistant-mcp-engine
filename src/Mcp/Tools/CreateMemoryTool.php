<?php

namespace Magicoli\AssistantMcpEngine\Mcp\Tools;

use Magicoli\AssistantMcpEngine\Mcp\Concerns\HasToolAvailability;
use Magicoli\AssistantMcpEngine\Mcp\ToolGroup;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantMemory;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;

/**
 * Ungated (no depends()): always registered, so the assistant can save its first memory. handle()
 * still needs a user and an assistant: the memory lands in that one assistant, owned by that user.
 */
#[Name('create_memory')]
#[Title('Create Memory')]
#[Description('Save a new memory card about one subject (a person, topic, project or place) for next time. A subject that already has a card gets a line with update_memory instead. Never save anything embarrassing, sensitive or overly personal.')]
class CreateMemoryTool extends Tool
{
    use HasToolAvailability;

    public function __construct(public ?AssistantUser $user = null, public ?Assistant $assistant = null) {}

    public function group(): ToolGroup
    {
        return ToolGroup::Memory;
    }

    public function handle(Request $request): Response
    {
        if (! $this->user || ! $this->assistant) {
            return Response::error('Memories need a signed-in user and an assistant.');
        }

        $name = $request->string('name')->value();

        $memory = new AssistantMemory([
            'owner_user_id' => $this->user->getAuthIdentifier(),
            'assistant_id' => $this->assistant->getKey(),
            'category' => $request->string('category')->value(),
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => $request->string('description')->value(),
            'content' => $request->string('content')->value(),
            'is_active' => true,
        ]);

        try {
            $memory->save();
        } catch (InvalidArgumentException $exception) {
            return Response::error($exception->getMessage().' Add a line to it with update_memory instead.');
        }

        return Response::json([
            'id' => $memory->id,
            'category' => $memory->category,
            'name' => $memory->name,
            'description' => $memory->description,
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()
                ->description('The subject itself (e.g. "Gîtes Mosaïques"), never one detail of it')
                ->required(),
            'category' => $schema->string()
                ->enum(['user', 'topics', 'projects', 'people'])
                ->description('user: about this person themselves. topics: a general subject. projects: a specific zone/business context. people: a named individual.')
                ->required(),
            'description' => $schema->string()
                ->description('Short — tells the model when this memory is relevant, always shown.')
                ->required(),
            'content' => $schema->string()
                ->description('Markdown bullet list, one short fact per line ("- ..."), as brief as a note to self, without restating the description: not prose. A correction says what to rely on or do. Fetched only once this memory is relevant.')
                ->required(),
        ];
    }
}
