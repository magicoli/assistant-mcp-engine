<?php

namespace Magicoli\AssistantMcpEngine\Mcp\Concerns;

use Laravel\Mcp\Request;
use Magicoli\AssistantMcpEngine\Models\AssistantMemory;

/**
 * Shared by every memory tool operating on one memory: resolves it through
 * AssistantMemory::forContext(), so a foreign memory_id comes back as an ordinary tool error the model
 * can react to, never as another user's or assistant's private memory. A bare findOrFail() would let
 * any authenticated MCP caller read or change any memory by id.
 */
trait ResolvesMemory
{
    protected function resolveMemory(Request $request): ?AssistantMemory
    {
        if (! $this->user) {
            return null;
        }

        return AssistantMemory::forContext($this->user, $this->assistant)
            ->firstWhere('id', $request->integer('memory_id'));
    }
}
