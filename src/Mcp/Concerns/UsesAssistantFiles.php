<?php

namespace Magicoli\AssistantMcpEngine\Mcp\Concerns;

use Laravel\Mcp\Response;
use Magicoli\AssistantMcpEngine\Mcp\ToolGroup;
use Magicoli\AssistantMcpEngine\Support\AssistantFiles;

/**
 * Shared by the file tools: the calling assistant's file space (AssistantFiles), the
 * tools' availability, and the path checks every tool makes before touching a file.
 */
trait UsesAssistantFiles
{
    use HasToolAvailability;

    protected function dependsOnAssistantFiles(): void
    {
        $this->depends(
            fn (): bool => AssistantFiles::for($this->assistant) !== null,
            __('tools.groups.files.unavailable_reason'),
        );
    }

    public function group(): ToolGroup
    {
        return ToolGroup::Files;
    }

    protected function files(): AssistantFiles
    {
        return AssistantFiles::for($this->assistant);
    }

    /** The normalized path, or an error when it would leave the file space. */
    protected function resolvePath(string $path): string|Response
    {
        return $this->files()->normalize($path)
            ?? Response::error("\"{$path}\" is outside your files.");
    }

    /** The normalized path, or an error unless it lies inside the assistant's own folder or a common folder. */
    protected function resolveWritablePath(string $path): string|Response
    {
        $resolved = $this->resolvePath($path);

        if ($resolved instanceof Response) {
            return $resolved;
        }

        $writable = implode(', ', [$this->files()->ownFolder(), ...$this->files()->commonFolders()]);

        return $this->files()->isWritable($resolved)
            ? $resolved
            : Response::error("\"{$path}\" is read only: you can only write and delete inside {$writable}");
    }
}
