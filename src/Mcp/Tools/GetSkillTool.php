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

#[Name('get_skill')]
#[Title('Get Skill')]
#[Description('Fetch the full content of one skill listed in your own instructions, by id — call this once a skill turns out to actually be relevant to the current conversation.')]
class GetSkillTool extends Tool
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

        return Response::json([
            'id' => $skill->id,
            'name' => $skill->name,
            'description' => $skill->description,
            'content' => $skill->content,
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
        ];
    }
}
