<?php

namespace Magicoli\AssistantMcpEngine\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Magicoli\AssistantMcpEngine\Ai\InWorld\InWorldMessage;
use Magicoli\AssistantMcpEngine\Ai\InWorld\InWorldTurn;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;

/**
 * POST /api/assistants/{assistant}/avatars/{avatar}/messages: a message the avatar received in-world.
 * Answers with the reply to send back to the same place (markers %not_for_me% and %quit% included)
 * and a status: ok, late (answered after the time for tools), busy (held for the conversation's next
 * turn), timeout or failed (reply is a short excuse).
 */
class AvatarMessageController
{
    public function __invoke(Request $request, Assistant $assistant, AssistantAvatar $avatar, InWorldTurn $turn): JsonResponse
    {
        $token = $request->user()?->currentAccessToken();

        abort_unless(
            $avatar->enabled
                && $token !== null
                && in_array($avatar->connectorAbility(), (array) ($token->abilities ?? []), true)
                && ($assistant->isOwnedBy($request->user()) || $request->user()->canAccessTenant($assistant)),
            403,
        );

        $data = $request->validate([
            'conversation' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_.:-]+$/'],
            'channel' => ['required', 'in:local,im,group'],
            'sender.name' => ['required', 'string', 'max:100'],
            'sender.id' => ['nullable', 'string', 'max:64'],
            'text' => ['required', 'string', 'max:20000'],
        ]);

        return response()->json($turn->handle(new InWorldMessage(
            avatar: $avatar,
            key: $data['conversation'],
            channel: $data['channel'],
            senderName: $data['sender']['name'],
            senderId: $data['sender']['id'] ?? null,
            text: $data['text'],
        )));
    }
}
