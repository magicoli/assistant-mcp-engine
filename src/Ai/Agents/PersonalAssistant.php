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
 * The in-app chat's counterpart to the external MCP surface (routes/ai.php) — same tools,
 * reached from a browser instead of an MCP client. Consumes the server's own tools rather
 * than reimplementing them: a tool is written once, against the MCP contract, and reachable
 * both ways.
 *
 * MCP is the shared capability layer, not an authentication layer — it's reachable via several
 * auth methods (web user > login > chat ui > mcp; external client > oauth > mcp; external
 * client > token > mcp), of which this is only one. The chat is already authenticated by
 * design (the user is logged in), so unlike an external client it has no business minting a
 * token and hitting the auth:sanctum-protected HTTP route just to reach tools that live in the
 * very same process — that used to happen here and crashed the chat the moment the route
 * started requiring a real Sanctum-guarded token. Directly using the same Tool instances
 * as the MCP server, which laravel/ai auto-wraps via Laravel\Ai\Tools\McpServerTool::supports().
 *
 * ToolResult is deliberately never broadcast (see the Chat page, which streams this agent's
 * turns over a Reverb channel): a mail tool's own result can carry a full message body, large
 * enough to risk the Pusher-protocol frame-size limit Reverb enforces too — the chat UI only
 * ever needs to know a tool ran, not its raw payload (the actual answer still arrives via
 * ordinary text_delta events regardless).
 */
#[WithoutBroadcasting(ToolResult::class)]
class PersonalAssistant implements Agent, Conversational, HasTools
{
    use Promptable, RemembersConversations;

    /**
     * Both nullable, both explicit-if-given: Filament::getTenant()/auth()->user() only
     * resolve anything inside an actual web request — chat's own queued turns (see the Chat
     * page's own send(), which passes both explicitly) run entirely inside a queue worker
     * process, with no panel booted and no session at all, where both facades would silently
     * return null and produce a context-less reply with none of this user's tools (mail,
     * skills) available. Left null here only for whatever still constructs this with no args —
     * every current caller runs inside a real request (tests, the tool-listing paths), where
     * the facade fallback is correct.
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
     * Unlike the MCP server path, laravel/ai's McpServerTool wrapper calls a raw tool
     * instance's name()/description()/schema()/handle() directly — nothing upstream
     * checks eligibleForRegistration() for this path, so it has to be done explicitly
     * here or an inactive tool (e.g. a mail tool with no mail account configured) would
     * stay fully callable from chat.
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
