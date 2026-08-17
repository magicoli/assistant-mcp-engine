<?php

namespace Magicoli\AssistantMcpEngine\Mcp\Concerns;

use Laravel\Mcp\Request;
use Magicoli\AssistantMcpEngine\Models\Memory;

/**
 * Shared by every memory tool that operates on one memory: resolves it through
 * Memory::forContext(), so a stray/foreign memory_id comes back as an ordinary tool
 * error the calling model can react to, rather than another user's or another
 * assistant's private memory. Load-bearing, not a convenience — a bare
 * Memory::findOrFail() here would let any authenticated MCP caller read or mutate any
 * memory in the table by id.
 */
trait ResolvesMemory
{
    protected function resolveMemory(Request $request): ?Memory
    {
        if (! $this->user) {
            return null;
        }

        return Memory::forContext($this->user, $this->assistant)
            ->firstWhere('id', $request->integer('memory_id'));
    }
}
