<?php

namespace Magicoli\AssistantMcpEngine\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;

/**
 * GET /api/assistants/{assistant}/avatars/{avatar}/connection: the avatar's login and in-world
 * settings, read by its connector at start, so they are set in one place and only the connector's
 * token sits in its environment.
 */
class AvatarConnectionController
{
    public function __invoke(Request $request, Assistant $assistant, AssistantAvatar $avatar): JsonResponse
    {
        abort_unless($avatar->acceptsConnector($request->user(), $assistant), 403);

        return response()->json($avatar->connection())->header('Cache-Control', 'no-store');
    }
}
