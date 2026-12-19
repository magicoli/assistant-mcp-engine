<?php

namespace Magicoli\AssistantMcpEngine\Mcp\Servers;

use Illuminate\Database\Eloquent\Model;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Passport\AccessToken;
use Laravel\Passport\Passport;
use Laravel\Sanctum\PersonalAccessToken;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Mcp\ToolRegistry;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;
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
     * The authorization half of the route's auth:sanctum (routes/ai.php): the token's owner must belong to
     * THIS assistant, the same check as the Filament panel's (AssistantUser::canAccessTenant()).
     */
    private function authorizedUser(Assistant $assistant): AssistantUser
    {
        $user = request()->user();

        abort_if(! $user || ! $user->canAccessTenant($assistant), 403);

        // An avatar connector's token only posts that avatar's messages (AvatarMessageController).
        $abilities = (array) ($user->currentAccessToken()->abilities ?? []);
        abort_if(in_array(AssistantAvatar::CONNECTOR_ABILITY, $abilities, true), 403);
        abort_unless($this->tokenReaches($user->currentAccessToken(), $assistant), 403);

        return $user;
    }

    /**
     * An MCP token reaches exactly one assistant: the one it is bound to, or else the first one
     * it reaches, which it is then bound to for good.
     */
    private function tokenReaches(mixed $token, Assistant $assistant): bool
    {
        $record = match (true) {
            $token instanceof PersonalAccessToken => $token,
            $token instanceof AccessToken => Passport::token()->newQuery()->find($token->oauth_access_token_id),
            default => null,
        };

        if (! $record instanceof Model) {
            return false;
        }

        if ($record->assistant_id === null) {
            // Conditional update: two first requests at once still bind the token only once.
            $record->newQuery()->whereKey($record->getKey())->whereNull('assistant_id')
                ->update(['assistant_id' => $assistant->id]);
            $record->refresh();
        }

        return (int) $record->assistant_id === $assistant->id;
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
