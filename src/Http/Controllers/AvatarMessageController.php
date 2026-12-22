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
 * turn), timeout or failed (reply is a short excuse). kind "note" marks the connector's own note,
 * context its part around a message.
 */
class AvatarMessageController
{
    public function __invoke(Request $request, Assistant $assistant, AssistantAvatar $avatar, InWorldTurn $turn): JsonResponse
    {
        abort_unless($avatar->acceptsConnector($request->user(), $assistant), 403);

        $data = $request->validate([
            'conversation' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_.:-]+$/'],
            'channel' => ['required', 'in:local,im,group'],
            'sender.name' => ['required', 'string', 'max:100'],
            'sender.id' => ['nullable', 'string', 'max:64'],
            'sender.handler' => ['sometimes', 'boolean'],
            'text' => ['required', 'string', 'max:20000'],
            'kind' => ['sometimes', 'in:message,note'],
            'context' => ['nullable', 'string', 'max:20000'],
        ]);

        return response()->json($turn->handle(new InWorldMessage(
            avatar: $avatar,
            key: $data['conversation'],
            channel: $data['channel'],
            senderName: $data['sender']['name'],
            senderId: $data['sender']['id'] ?? null,
            text: $data['text'],
            fromHandler: (bool) ($data['sender']['handler'] ?? false),
            note: ($data['kind'] ?? 'message') === 'note',
            context: $data['context'] ?? null,
        )));
    }
}
