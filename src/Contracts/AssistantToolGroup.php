<?php

namespace Magicoli\AssistantMcpEngine\Contracts;

use BackedEnum;

/**
 * A group of tools as the ToolsWidget shows it. The engine's own groups are ToolGroup; a host app
 * describes the groups of its own tools with an enum of its own.
 */
interface AssistantToolGroup extends BackedEnum
{
    public function label(): string;

    /** A caption always shown under the label, or null. */
    public function requirement(): ?string;

    /** Where to set what the group needs, or null. */
    public function configUrl(): ?string;
}
