<?php

namespace Magicoli\AssistantMcpEngine\Mcp\Concerns;

use Magicoli\AssistantMcpEngine\Concerns\HasDependency;
use Magicoli\AssistantMcpEngine\Mcp\ToolGroup;

/**
 * The one tool-specific piece on top of the generic Concerns\HasDependency:
 * Laravel MCP's Primitive::eligibleForRegistration() looks for a shouldRegister()
 * method by name, and the widget needs each tool to say which group it belongs to for
 * display — everything else (depends(), isMet(), isActive(), isEnabled()) is the
 * shared mechanism, unmodified.
 */
trait HasToolAvailability
{
    use HasDependency;

    public function shouldRegister(): bool
    {
        return $this->isEnabled();
    }

    public function group(): ToolGroup
    {
        return ToolGroup::Base;
    }
}
