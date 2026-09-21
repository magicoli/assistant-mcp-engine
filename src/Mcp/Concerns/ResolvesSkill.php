<?php

namespace Magicoli\AssistantMcpEngine\Mcp\Concerns;

use Laravel\Mcp\Request;
use Magicoli\AssistantMcpEngine\Models\AssistantSkill;

/**
 * Shared by every skill tool operating on one skill: resolves it through AssistantSkill::forContext(),
 * so a foreign skill_id comes back as an ordinary tool error the model can react to, never as another
 * user's or assistant's private skill. A bare findOrFail() would let any authenticated MCP caller read
 * or change any skill by id.
 */
trait ResolvesSkill
{
    protected function resolveSkill(Request $request): ?AssistantSkill
    {
        if (! $this->user) {
            return null;
        }

        return AssistantSkill::forContext($this->user, $this->assistant)
            ->firstWhere('id', $request->integer('skill_id'));
    }
}
