<?php

namespace Magicoli\AssistantMcpEngine\Mcp\Concerns;

use Laravel\Mcp\Request;
use Magicoli\AssistantMcpEngine\Models\AssistantSkill;

/**
 * Shared by every skill tool that operates on one skill: resolves it through
 * AssistantSkill::forContext(), so a stray/foreign skill_id comes back as an ordinary tool
 * error the calling model can react to, rather than another user's or another
 * assistant's private skill. Load-bearing, not a convenience — a bare
 * AssistantSkill::findOrFail() here would let any authenticated MCP caller read or mutate any
 * skill in the table by id.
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
