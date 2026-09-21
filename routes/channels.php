<?php

use Illuminate\Support\Facades\Broadcast;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Models\Assistant;

/**
 * Chat's streaming updates, scoped to one user within one assistant rather than to one conversation,
 * whose id is only known once the queue job finishes. Authorized like the MCP path
 * (PersonalAssistantServer::authorizedUser()).
 */
Broadcast::channel('chat.{assistantId}.{userId}', function (AssistantUser $user, int $assistantId, int $userId): bool {
    if ($user->getAuthIdentifier() !== $userId) {
        return false;
    }

    $assistant = Assistant::find($assistantId);

    return $assistant !== null && $user->canAccessTenant($assistant);
});
