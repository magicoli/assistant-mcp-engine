<?php

namespace Magicoli\AssistantMcpEngine\Mcp\Tools;

use Magicoli\AssistantMcpEngine\Mcp\Concerns\HasToolAvailability;
use Magicoli\AssistantMcpEngine\Mcp\Concerns\ResolvesSkill;
use Magicoli\AssistantMcpEngine\Mcp\ToolGroup;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantSkill;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;

#[Name('update_skill')]
#[Title('Update Skill')]
#[Description("Update an existing skill's name, description, content, or active state. Only fields actually provided are changed. Only call this when the person explicitly asks you to update or correct a skill — skills are deliberate, user-curated reference material, never rewritten on your own initiative just because something in a reply turned out wrong; a memory (create_memory/update_memory) is the right place for a correction you noticed yourself.")]
class UpdateSkillTool extends Tool
{
    use HasToolAvailability;
    use ResolvesSkill;

    public function __construct(public ?AssistantUser $user = null, public ?Assistant $assistant = null)
    {
        $this->depends(
            fn (): bool => $this->user && AssistantSkill::forContext($this->user, $this->assistant)->isNotEmpty(),
            __('tools.groups.skill.unavailable_reason'),
        );
    }

    public function group(): ToolGroup
    {
        return ToolGroup::Skill;
    }

    public function handle(Request $request): Response
    {
        $skill = $this->resolveSkill($request);

        if (! $skill) {
            return Response::error("No skill with id {$request->integer('skill_id')}.");
        }

        // resolveSkill() (via forContext()) only proves this skill is visible to $user —
        // deliberately true for every member of an assistant that owns it. Editing needs
        // the separate, narrower canBeEditedBy() check: a plain member can see a shared
        // assistant-owned skill but must not be able to rewrite it.
        if (! $skill->canBeEditedBy($this->user)) {
            return Response::error('You are not authorized to edit this skill.');
        }

        $skill->fill(array_filter([
            'name' => $request->string('name')->value() ?: null,
            'description' => $request->string('description')->value() ?: null,
            'content' => $request->string('content')->value() ?: null,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : null,
        ], fn (mixed $value): bool => $value !== null));

        $skill->save();

        return Response::json([
            'id' => $skill->id,
            'name' => $skill->name,
            'description' => $skill->description,
            'content' => $skill->content,
            'is_active' => $skill->is_active,
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'skill_id' => $schema->integer()
                ->description('id of one of the skills listed in your instructions')
                ->required(),
            'name' => $schema->string(),
            'description' => $schema->string()
                ->description('Short — tells the model when this skill is relevant, always shown.'),
            'content' => $schema->string()
                ->description('Full instructions, fetched only once this skill is relevant.'),
            'is_active' => $schema->boolean(),
        ];
    }
}
