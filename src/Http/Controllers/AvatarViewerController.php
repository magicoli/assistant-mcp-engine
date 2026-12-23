<?php

namespace Magicoli\AssistantMcpEngine\Http\Controllers;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;

/**
 * PUT /api/assistants/{assistant}/avatars/{avatar}/viewer: the avatar's viewer says it is there and what
 * it offers, wherever it runs. `live` is the host:port of its live view (noVNC, last pictures), `door`
 * the host:port of its HUD door, both on a host of config('assistant-mcp-engine.eyes.hosts').
 */
class AvatarViewerController
{
    public function __invoke(Request $request, Assistant $assistant, AssistantAvatar $avatar): Response
    {
        abort_unless($avatar->acceptsConnector($request->user(), $assistant), 403);

        $viewer = $request->validate([
            'name' => ['nullable', 'string', 'max:100'],
            'self' => ['boolean'],
            'live' => ['required', 'string', $this->address()],
            'door' => ['nullable', 'string', $this->address()],
            'commands' => ['array'],
        ]);

        $avatar->forceFill(['viewer' => $viewer, 'viewer_seen_at' => now()])->save();

        return response()->noContent();
    }

    /** A host:port on one of the allowed hosts, nothing more. */
    private function address(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $hosts = (array) config('assistant-mcp-engine.eyes.hosts');

            if (! is_string($value) || ! preg_match('/^([A-Za-z0-9.-]+):(\d{1,5})$/', $value, $match) || ! in_array($match[1], $hosts, true) || (int) $match[2] > 65535) {
                $fail(__('avatars.viewer.address', ['hosts' => implode(', ', $hosts)]));
            }
        };
    }
}
