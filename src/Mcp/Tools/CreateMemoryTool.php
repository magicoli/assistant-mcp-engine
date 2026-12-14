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
#[Description("Save something worth remembering for next time, in a NEW memory card: a fact about this person, a topic, a project, a place, or someone they mentioned. Your memories are your own: no other assistant sees them. ONE card per real-world subject, not one per fact: name it after the subject itself (e.g. 'Gîtes Mosaïques'), never after one detail (never 'Gîtes Mosaïques - Pas de climatisation'). If the subject already has a card in the list in your instructions, do not create another one: add a line to it with update_memory. Content is a markdown bullet list, one short fact per line (\"- ...\"), not prose. Write the fact itself, as briefly as a note to self, without restating the description or why it is remembered. Phrase a correction as what to rely on or do, not as a negative statement. Note the places you visited with the person (name, region, what you did there). Don't save anything embarrassing, sensitive, or overly personal that merely came up in conversation.")]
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
            'name' => $schema->string()->required(),
            'category' => $schema->string()
                ->enum(['user', 'topics', 'projects', 'people'])
                ->description('user: about this person themselves. topics: a general subject. projects: a specific zone/business context. people: a named individual.')
                ->required(),
            'description' => $schema->string()
                ->description('Short — tells the model when this memory is relevant, always shown.')
                ->required(),
            'content' => $schema->string()
                ->description('Markdown bullet list, one short fact per line ("- ..."), fetched only once this memory is relevant. Not prose, not paragraphs.')
                ->required(),
        ];
    }
}
