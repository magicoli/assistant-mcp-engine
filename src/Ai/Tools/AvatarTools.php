<?php

namespace Magicoli\AssistantMcpEngine\Ai\Tools;

use Illuminate\Support\Facades\Log;
use Laravel\Mcp\Client\Primitives\Tool;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;
use Throwable;

/**
 * Every tool the connectors of an assistant's enabled avatars offer: a connector's own deny list is the
 * only filter. A connector that does not answer only takes its own avatar's tools away, never the
 * conversation.
 */
class AvatarTools
{
    /**
     * @param  list<string>  $handlerUrls  the links the assistant's owner gave in the conversation (see AvatarTool)
     * @return array<int, AvatarTool>
     */
    public static function for(?Assistant $assistant, array $handlerUrls = []): array
    {
        if (! $assistant) {
            return [];
        }

        $avatars = $assistant->avatars()->where('enabled', true)->orderBy('id')->get();
        $prefixed = $avatars->count() > 1;

        return $avatars
            ->flatMap(fn (AssistantAvatar $avatar): array => static::forAvatar($avatar, $prefixed, $handlerUrls))
            ->all();
    }

    /**
     * @param  list<string>  $handlerUrls
     * @return array<int, AvatarTool>
     */
    public static function forAvatar(AssistantAvatar $avatar, bool $prefixed = false, array $handlerUrls = []): array
    {
        try {
            $client = $avatar->mcpClient();
            $tools = $client->tools();
        } catch (Throwable $exception) {
            Log::warning("Avatar {$avatar->getKey()}: connector unreachable, its tools are left out.", [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            return [];
        }

        return $tools
            // The connector's own tools for PamCP (the lines of a queued turn): never the model's.
            ->reject(fn (Tool $tool): bool => str_starts_with($tool->name, 'pamcp_'))
            // The engine opens web pages itself, by the same rule with or without an avatar (see WebFetchAccess).
            ->reject(fn (Tool $tool): bool => $tool->name === 'web_fetch')
            ->map(fn (Tool $tool): AvatarTool => new AvatarTool(
                $tool,
                $prefixed ? $avatar->toolPrefix() : '',
                $prefixed ? $avatar->label : null,
                $client,
                $handlerUrls,
                $avatar->assistant?->webFetchDomains() ?? [],
            ))
            ->values()
            ->all();
    }
}
