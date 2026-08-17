<?php

use Illuminate\Support\Facades\Broadcast;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Models\Assistant;

/**
 * Chat's own streaming updates — scoped to one user within one assistant, not to a single
 * conversation (a stream's own conversation id isn't known until the queue job finishes; see
 * the Chat page). Same authorization laravel/ai's own MCP path already uses (see
 * PersonalAssistantServer::authorizedUser()), reused here rather than reinvented.
 */
Broadcast::channel('chat.{assistantId}.{userId}', function (AssistantUser $user, int $assistantId, int $userId): bool {
    if ($user->getAuthIdentifier() !== $userId) {
        return false;
    }

    $assistant = Assistant::find($assistantId);

    return $assistant !== null && $user->canAccessTenant($assistant);
});
