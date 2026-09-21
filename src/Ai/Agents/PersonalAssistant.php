<?php

namespace Magicoli\AssistantMcpEngine\Ai\Agents;

use Filament\Facades\Filament;
use Laravel\Ai\Attributes\WithoutBroadcasting;
use Laravel\Ai\Concerns\RemembersConversations;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Promptable;
use Laravel\Ai\Streaming\Events\ToolResult;
use Laravel\Mcp\Server\Tool;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Mcp\ToolRegistry;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Support\InstructionsBuilder;
use Stringable;

/**
 * The in-app chat's counterpart to the external MCP surface (routes/ai.php): the same tools, reached
 * from a browser through the MCP server's own Tool instances (which laravel/ai wraps through
 * McpServerTool::supports()) instead of the auth:sanctum HTTP route.
 *
 * ToolResult is never broadcast: a mail tool's result can carry a whole message body, large enough to
 * hit the frame-size limit of the Pusher protocol, and the UI only needs to know that a tool ran.
 */
#[WithoutBroadcasting(ToolResult::class)]
class PersonalAssistant implements Agent, Conversational, HasTools
{
    use Promptable, RemembersConversations;

    /**
     * Both are optional and explicit when given: Filament::getTenant() and auth()->user() resolve nothing
     * in a queue worker, where chat turns run (see the Chat page's send()). Left null only by callers
     * running inside a real request.
     */
    public function __construct(
        protected ?AssistantUser $chatUser = null,
        protected ?Assistant $chatAssistant = null,
    ) {}

    /**
     * See InstructionsBuilder, the single place both this and the MCP server (which
     * has neither, no auth/tenant there yet) build their instructions from.
     */
    public function instructions(): Stringable|string
    {
        return InstructionsBuilder::build($this->chatAssistant ?? Filament::getTenant(), $this->chatUser ?? auth()->user());
    }

    /**
     * The tools available to this user and assistant. laravel/ai's McpServerTool wrapper calls a raw tool
     * directly, so eligibleForRegistration() is checked here: an inactive tool (a mail tool without a mail
     * account, say) must not stay callable from the chat.
     *
     * @return Tool[]
     */
    public function tools(): iterable
    {
        return collect(
            ToolRegistry::tools()
                ->user($this->chatUser ?? auth()->user())
                ->assistant($this->chatAssistant ?? Filament::getTenant())
                ->get()
        )
            ->filter(fn (Tool $tool): bool => $tool->eligibleForRegistration())
            ->values()
            ->all();
    }
}
