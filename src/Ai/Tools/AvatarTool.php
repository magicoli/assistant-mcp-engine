<?php

namespace Magicoli\AssistantMcpEngine\Ai\Tools;

/**
 * A connector tool of an avatar: the connector's own name, or a per-avatar prefix and the avatar's
 * label when an assistant has several avatars, so each tool says which avatar it drives.
 */
class AvatarTool extends McpServerTool
{
    public function __construct(object $tool, string $prefix = '', protected ?string $avatarLabel = null)
    {
        parent::__construct($tool, $prefix);
    }

    public function description(): string
    {
        $description = parent::description();

        return $this->avatarLabel ? "[{$this->avatarLabel}] {$description}" : $description;
    }
}
