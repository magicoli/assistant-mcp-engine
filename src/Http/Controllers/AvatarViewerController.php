<?php

namespace Magicoli\AssistantMcpEngine\Http\Controllers;

use Illuminate\Http\Response;
use Magicoli\AssistantMcpEngine\Http\Requests\ViewerAnnouncementRequest;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;

/** PUT /api/assistants/{assistant}/avatars/{avatar}/viewer: the avatar's viewer says it is there and what it offers. */
class AvatarViewerController
{
    public function __invoke(ViewerAnnouncementRequest $request, Assistant $assistant, AssistantAvatar $avatar): Response
    {
        abort_unless($avatar->acceptsConnector($request->user(), $assistant), 403);

        $avatar->forceFill(['viewer' => $request->validated(), 'viewer_seen_at' => now()])->save();

        return response()->noContent();
    }
}
