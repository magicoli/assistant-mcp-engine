<?php

namespace Magicoli\AssistantMcpEngine\Mcp\Concerns;

use Magicoli\AssistantMcpEngine\Concerns\HasDependency;
use Magicoli\AssistantMcpEngine\Contracts\AssistantToolGroup;
use Magicoli\AssistantMcpEngine\Mcp\ToolGroup;

/**
 * The one tool-specific piece on top of the generic HasDependency: Laravel MCP's
 * Primitive::eligibleForRegistration() looks for a shouldRegister() method by name, and the widget
 * needs each tool to name its group for display.
 */
trait HasToolAvailability
{
    use HasDependency;

    public function shouldRegister(): bool
    {
        return $this->isEnabled();
    }

    public function group(): AssistantToolGroup
    {
        return ToolGroup::Base;
    }
}
