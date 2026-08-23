<?php

namespace Magicoli\AssistantMcpEngine\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Mcp\Concerns\HasToolAvailability;
use Magicoli\AssistantMcpEngine\Mcp\ToolGroup;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantSkill;

/**
 * Deliberately ungated (no depends()) — always registered, since the whole point is
 * letting the assistant create the very first skill from nothing. "Ungated" means
 * always registered, not unauthenticated: handle() still guards against a missing
 * user, and against a non-administering member asking for an assistant-owned skill —
 * a privilege-escalation path the Filament form's own owner_type guard doesn't cover,
 * since this is a different surface entirely.
 */
#[Name('create_skill')]
#[Title('Create Skill')]
#[Description("Create a new skill: business-specific instructions, rules, or context the assistant should apply when relevant. Only call this when the person explicitly asks you to save something as a skill ('enregistre ça comme skill', 'fais-en une skill', or the same idea in any language/wording) — unlike memory, never create one on your own initiative just because something came up that seems worth keeping; that's what create_memory is for. Content is general, reusable reference material (pricing logic, house rules, tone) meant to apply across many future requests — never a one-off calculation or answer for the single specific request at hand (particular dates, a computed total for one booking); that belongs in the chat reply itself. Owned by the current user by default (usable across all of their own assistants, or only one if 'assistant_id' is given); pass owner='assistant' only when explicitly asked to make it shared with everyone on the current assistant, which requires administering that assistant.")]
class CreateSkillTool extends Tool
{
    use HasToolAvailability;

    public function __construct(public ?AssistantUser $user = null, public ?Assistant $assistant = null) {}

    public function group(): ToolGroup
    {
        return ToolGroup::Skill;
    }

    public function handle(Request $request): Response
    {
        if (! $this->user) {
            return Response::error('No signed-in user to own this skill.');
        }

        $owner = $request->string('owner', 'me')->value();

        if ($owner === 'assistant' && ! $this->assistant?->isAdministeredBy($this->user)) {
            return Response::error('Only an administrator of the current assistant can create a skill shared with everyone on it.');
        }

        $name = $request->string('name')->value();

        $skill = new AssistantSkill([
            'owner_user_id' => $owner === 'assistant' ? null : $this->user->getAuthIdentifier(),
            'owner_assistant_id' => $owner === 'assistant' ? $this->assistant->getKey() : null,
            'assistant_id' => ($owner === 'assistant' ? null : $request->integer('assistant_id')) ?: null,
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => $request->string('description')->value(),
            'content' => $request->string('content')->value(),
            'is_active' => true,
        ]);

        $skill->save();

        return Response::json([
            'id' => $skill->id,
            'name' => $skill->name,
            'description' => $skill->description,
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->required(),
            'description' => $schema->string()
                ->description('Short — tells the model when this skill is relevant, always shown.')
                ->required(),
            'content' => $schema->string()
                ->description('Full instructions, fetched only once this skill is relevant.')
                ->required(),
            'owner' => $schema->string()
                ->enum(['me', 'assistant'])
                ->description("'me' (default): owned by the current user. 'assistant': shared with everyone on the current assistant — requires administering it.")
                ->default('me'),
            'assistant_id' => $schema->integer()
                ->description("Only for owner='me': restrict this skill to one specific assistant instead of all of the owner's own."),
        ];
    }
}
