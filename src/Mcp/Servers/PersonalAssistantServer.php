<?php

namespace Magicoli\AssistantMcpEngine\Mcp\Servers;

use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Name;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Mcp\ToolRegistry;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Support\InstructionsBuilder;

#[Name('Personal Assistant MCP')]
class PersonalAssistantServer extends Server
{
    protected array $resources = [
        //
    ];

    protected array $prompts = [
        //
    ];

    /**
     * No #[Instructions(...)] attribute: it always takes priority over the
     * $instructions property below, which would make this dynamic value unreachable.
     */
    protected function boot(): void
    {
        $this->version = config('app.version');

        $assistant = $this->resolveAssistant();
        $user = $assistant ? $this->authorizedUser($assistant) : null;

        $this->tools = ToolRegistry::tools()->user($user)->assistant($assistant)->server($this)->get();

        $this->instructions = InstructionsBuilder::build($assistant, $user);
    }

    /**
     * The {assistant} route parameter routes/ai.php's web() registration declares — absent for
     * the stdio/local path (php artisan mcp:start, no HTTP request to have a route on), which is
     * how this stays the same generic, no-context server it always was there.
     */
    private function resolveAssistant(): ?Assistant
    {
        $slug = request()->route('assistant');

        return $slug ? Assistant::where('slug', $slug)->firstOrFail() : null;
    }

    /**
     * auth:sanctum (routes/ai.php) already required a valid bearer token to reach here at all —
     * this is the authorization half: the token's owner must actually belong to THIS assistant,
     * the same check (AssistantUser::canAccessTenant()) that already guards the Filament panel
     * itself.
     */
    private function authorizedUser(Assistant $assistant): AssistantUser
    {
        $user = request()->user();

        abort_if(! $user || ! $user->canAccessTenant($assistant), 403);

        return $user;
    }

    /**
     * Get the server's tools.
     */
    public function getTools(): array
    {
        return $this->tools;
    }

    /**
     * Get the server's resources.
     */
    public function getResources(): array
    {
        return $this->resources;
    }

    /**
     * Get the server's prompts.
     */
    public function getPrompts(): array
    {
        return $this->prompts;
    }

    /**
     * Get the server's instructions.
     */
    public function getInstructions(): string
    {
        return $this->instructions;
    }
}
