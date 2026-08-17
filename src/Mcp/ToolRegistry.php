<?php

namespace Magicoli\AssistantMcpEngine\Mcp;

use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Tool;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Mcp\Tools\ConnectionInfoTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\CreateMemoryTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\CreateSkillTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\GetMemoryTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\GetSkillTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\ListMailAccountsTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\ListMailMessagesTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\MoveMailMessageTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\ReadMailMessageTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\SendMailMessageTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\ServerInfoTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\UpdateMemoryTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\UpdateSkillTool;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;

/**
 * Fluent tool builder — accumulates context via chained setters, then resolves a list
 * of tool classes against it. Each tool's constructor is inspected via reflection; a
 * param whose type matches a known context type gets that context's current value,
 * anything else gets its own declared default. New context types are a new protected
 * property + a new chainable setter + a new match arm — existing callers that never
 * call the new setter are unaffected.
 *
 * Not container auto-resolution: every tool's constructor param is nullable-with-default,
 * so a missing container binding would silently construct a tool with null instead of
 * erroring — a mail tool would just go permanently inactive with no signal why. This
 * stays explicit and inspectable instead.
 *
 * The registry itself owns the canonical list (via tools()), not whoever constructs
 * it — the whole point of centralizing this is that it's the one place tool discovery
 * (a directory scan, package-contributed tools) will eventually live, and that only
 * works if nothing outside this class also gets to hand it a list.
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
     * The single source of truth for which tools this app offers, and in what order —
     * every consumer (the MCP server, the in-app chat agent, the dashboard widget)
     * calls this rather than declaring its own copy, which is what let them drift out
     * of order with each other before this existed.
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
            SendMailMessageTool::class,
            MoveMailMessageTool::class,

            // Skills
            GetSkillTool::class,
            CreateSkillTool::class,
            UpdateSkillTool::class,

            // Memories
            GetMemoryTool::class,
            CreateMemoryTool::class,
            UpdateMemoryTool::class,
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
