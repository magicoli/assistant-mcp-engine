<?php

namespace Magicoli\AssistantMcpEngine\Mcp;

use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Tool;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Mcp\Tools\ConnectionInfoTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\CreateMemoryTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\DeleteFileTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\DeleteMailDraftTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\GetMemoryTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\GetSkillTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\ListFilesTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\ListMailAccountsTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\ListMailMessagesTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\MoveMailMessageTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\ReadFileTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\ReadMailAttachmentTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\ReadMailMessageTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\RequestMailAttachmentUploadTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\SaveMailDraftTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\SendMailMessageTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\ServerInfoTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\ShareToTalkTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\UpdateMemoryTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\UploadFileTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\WriteFileTool;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;

/**
 * Fluent tool builder: chained setters accumulate context, then tools() resolves the tool classes
 * against it. Each tool's constructor is inspected by reflection: a parameter whose type matches a
 * known context type gets its value, any other gets its default. A new context type is a new
 * property, setter and match arm.
 *
 * Not container auto-resolution: every constructor parameter is nullable with a default, so a missing
 * binding would silently build a tool with null and leave it inactive with no signal.
 */
class ToolRegistry
{
    protected ?AssistantUser $user = null;

    protected ?Assistant $assistant = null;

    protected ?Server $server = null;

    /**
     * @param  array<int, class-string<Tool>>  $toolClasses
     */
    public function __construct(protected array $toolClasses) {}

    /**
     * The single source of truth for the tools this app offers and their order, used by the MCP server,
     * the in-app chat agent and the dashboard widget.
     */
    public static function tools(): static
    {
        return new static([
            // App base
            ServerInfoTool::class,
            ConnectionInfoTool::class,

            // Mail access
            ListMailAccountsTool::class,
            ListMailMessagesTool::class,
            ReadMailMessageTool::class,
            ReadMailAttachmentTool::class,
            SendMailMessageTool::class,
            SaveMailDraftTool::class,
            DeleteMailDraftTool::class,
            RequestMailAttachmentUploadTool::class,
            MoveMailMessageTool::class,

            // Skills: read-only for assistants, maintained by the user in the panel
            GetSkillTool::class,

            // Memories
            GetMemoryTool::class,
            CreateMemoryTool::class,
            UpdateMemoryTool::class,

            // Files: the assistant's own Nextcloud folder and the common folders, plus folders shared with it (read only)
            ListFilesTool::class,
            ReadFileTool::class,
            WriteFileTool::class,
            DeleteFileTool::class,
            UploadFileTool::class,
            ShareToTalkTool::class,

            // The host app's own
            ...config('assistant-mcp-engine.tools', []),
        ]);
    }

    public function user(?AssistantUser $user): static
    {
        $this->user = $user;

        return $this;
    }

    public function assistant(?Assistant $assistant): static
    {
        $this->assistant = $assistant;

        return $this;
    }

    public function server(?Server $server): static
    {
        $this->server = $server;

        return $this;
    }

    /**
     * @return array<int, Tool>
     */
    public function get(): array
    {
        return array_map($this->build(...), $this->toolClasses);
    }

    /**
     * @param  class-string<Tool>  $class
     */
    protected function build(string $class): Tool
    {
        $parameters = (new ReflectionClass($class))->getConstructor()?->getParameters() ?? [];

        return new $class(...array_map($this->resolveParameter(...), $parameters));
    }

    protected function resolveParameter(ReflectionParameter $parameter): mixed
    {
        $type = $parameter->getType();
        $typeName = $type instanceof ReflectionNamedType ? $type->getName() : null;

        return match ($typeName) {
            AssistantUser::class => $this->user,
            Assistant::class => $this->assistant,
            Server::class => $this->server,
            default => $parameter->isDefaultValueAvailable() ? $parameter->getDefaultValue() : null,
        };
    }
}
