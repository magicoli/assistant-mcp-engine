<?php

namespace Magicoli\AssistantMcpEngine\Ai\Tools;

use Illuminate\Support\Facades\Log;
use Laravel\Mcp\Client\Primitives\Tool;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;
use Throwable;

/**
 * The connector tools of an assistant's enabled avatars, limited to each avatar's toolNames(). A
 * connector that does not answer only takes its own avatar's tools away, never the conversation.
 */
class AvatarTools
{
    /**
     * @return array<int, AvatarTool>
     */
    public static function for(?Assistant $assistant): array
    {
        if (! $assistant) {
            return [];
        }

        $avatars = $assistant->avatars()->where('enabled', true)->orderBy('id')->get();
        $prefixed = $avatars->count() > 1;

        return $avatars
            ->flatMap(fn (AssistantAvatar $avatar): array => static::forAvatar($avatar, $prefixed))
            ->all();
    }

    /**
     * @return array<int, AvatarTool>
     */
    public static function forAvatar(AssistantAvatar $avatar, bool $prefixed = false): array
    {
        $names = $avatar->toolNames();

        try {
            $tools = $avatar->mcpClient()->tools();
        } catch (Throwable $exception) {
            Log::warning("Avatar {$avatar->getKey()}: connector unreachable, its tools are left out.", [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            return [];
        }

        return $tools
            ->filter(fn (Tool $tool): bool => in_array($tool->name, $names, true))
            ->map(fn (Tool $tool): AvatarTool => new AvatarTool(
                $tool,
                $prefixed ? $avatar->toolPrefix() : '',
                $prefixed ? $avatar->label : null,
            ))
            ->values()
            ->all();
    }
}
