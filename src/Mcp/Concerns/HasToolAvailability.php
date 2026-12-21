<?php

namespace Magicoli\AssistantMcpEngine\Mcp\Concerns;

use Magicoli\AssistantMcpEngine\Concerns\HasDependency;
use Magicoli\AssistantMcpEngine\Contracts\AssistantToolGroup;
use Illuminate\Support\Facades\Lang;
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

    /** The tool's name for people, in their language; its MCP title when no translation exists. */
    public function label(): string
    {
        $key = "tools.registered.{$this->name()}.name";

        return Lang::has($key) ? __($key) : $this->title();
    }

    /** What the tool does, in one line for people, in their language; its description when no translation exists. */
    public function summary(): string
    {
        $key = "tools.registered.{$this->name()}.summary";

        return Lang::has($key) ? __($key) : $this->description();
    }
}
