<?php

namespace Magicoli\AssistantMcpEngine\Http\Controllers;

use Illuminate\Http\Response;
use Magicoli\AssistantMcpEngine\Http\Requests\ViewerAnnouncementRequest;
use Magicoli\AssistantMcpEngine\Models\AssistantCamera;

/** PUT /api/cameras/{camera}/viewer: a shared camera's viewer says it is there and what it offers. */
class CameraViewerController
{
    public function __invoke(ViewerAnnouncementRequest $request, AssistantCamera $camera): Response
    {
        abort_unless($camera->acceptsAnnounce($request->user()), 403);

        $camera->forceFill(['viewer' => $request->validated(), 'viewer_seen_at' => now()])->save();

        return response()->noContent();
    }
}
