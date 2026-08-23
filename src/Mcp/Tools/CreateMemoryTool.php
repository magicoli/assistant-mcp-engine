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
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;

/**
 * Deliberately ungated (no depends()) — always registered, since the whole point is
 * letting the assistant save its very first memory unprompted, the moment it learns
 * something worth remembering. "Ungated" means always registered, not unauthenticated:
 * handle() still guards against a missing user, and against a non-administering member
 * asking for an assistant-owned memory — a privilege-escalation path the Filament
 * form's own owner_type guard doesn't cover, since this is a different surface
 * entirely. Same rule as CreateSkillTool, reused deliberately rather than invented
 * fresh for this tool.
 */
#[Name('create_memory')]
#[Title('Create Memory')]
#[Description("Save something worth remembering for next time — a fact about this person, a topic, a project, or someone they mentioned. ONE memory per real-world subject, not one per fact — name and category it after the subject itself (e.g. 'Gîtes Mosaïques'), never after the specific detail (never 'Gîtes Mosaïques - Pas de climatisation', never 'Gîtes Mosaïques - Âge des enfants'). A second, unrelated detail about a subject that already has a memory (check the list in your instructions) is still not a reason to create a second one — call update_memory and add it there instead, even if it's a completely different kind of fact. Content is a markdown bullet list — one short fact or rule per line, same format as Claude's own memory — not prose, not paragraphs. The description already says what it's for and when it applies, so content must not restate that or explain why it's being remembered; just the rule itself, as briefly as a note to self. Phrase a correction as what to rely on or do, not as a repeated negative statement — same reason skills avoid stating a negative directly: it tends to resurface verbatim in what you write. Owned by the current user by default (usable across all of their own assistants, or only one if 'assistant_id' is given); pass owner='assistant' only when it should apply to everyone on the current assistant, which requires administering that assistant. Don't save anything embarrassing, sensitive, or overly personal that merely came up in conversation — only what's clearly useful to remember for next time.")]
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
        if (! $this->user) {
            return Response::error('No signed-in user to own this memory.');
        }

        $owner = $request->string('owner', 'me')->value();

        if ($owner === 'assistant' && ! $this->assistant?->isAdministeredBy($this->user)) {
            return Response::error('Only an administrator of the current assistant can create a memory shared with everyone on it.');
        }

        $name = $request->string('name')->value();

        $memory = new AssistantMemory([
            'owner_user_id' => $owner === 'assistant' ? null : $this->user->getAuthIdentifier(),
            'owner_assistant_id' => $owner === 'assistant' ? $this->assistant->getKey() : null,
            'assistant_id' => ($owner === 'assistant' ? null : $request->integer('assistant_id')) ?: null,
            'category' => $request->string('category')->value(),
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => $request->string('description')->value(),
            'content' => $request->string('content')->value(),
            'is_active' => true,
        ]);

        $memory->save();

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
                ->description('Markdown bullet list, one short fact or rule per line ("- ..."), fetched only once this memory is relevant. Not prose, not paragraphs.')
                ->required(),
            'owner' => $schema->string()
                ->enum(['me', 'assistant'])
                ->description("'me' (default): owned by the current user. 'assistant': shared with everyone on the current assistant — requires administering it.")
                ->default('me'),
            'assistant_id' => $schema->integer()
                ->description("Only for owner='me': restrict this memory to one specific assistant instead of all of the owner's own."),
        ];
    }
}
