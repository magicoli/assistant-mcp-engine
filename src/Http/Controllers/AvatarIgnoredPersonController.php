<?php

namespace Magicoli\AssistantMcpEngine\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;
use Magicoli\AssistantMcpEngine\Models\AssistantIgnoredPerson;

/**
 * POST /api/assistants/{assistant}/avatars/{avatar}/ignored-people: an ignored person wrote to the avatar
 * privately, from its connector. Their words are not sent, and no model is involved: the first message is
 * answered by a warning, the next one lifts the ignore for this assistant and the others of its owner.
 *
 * Answers with "ignored" (still so after this message) and "say", the text to send them, or ''.
 */
class AvatarIgnoredPersonController
{
    public function __invoke(Request $request, Assistant $assistant, AssistantAvatar $avatar): JsonResponse
    {
        abort_unless($avatar->acceptsConnector($request->user(), $assistant), 403);

        $data = $request->validate([
            'person' => ['required', 'uuid'],
            'language' => ['sometimes', 'nullable', 'string', 'max:5'],
        ]);
        $say = AssistantIgnoredPerson::privateMessage($data['person'], $assistant->owner_id, $data['language'] ?? 'en');

        return response()->json(['ignored' => $say !== null, 'say' => $say ?? '']);
    }
}
