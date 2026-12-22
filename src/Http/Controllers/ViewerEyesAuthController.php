<?php

namespace Magicoli\AssistantMcpEngine\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;
use Magicoli\AssistantMcpEngine\Support\ViewerEyes;

/**
 * GET /eyes-auth: the web server's forward_auth for the browser's part of a viewer (live view,
 * pictures) under config('assistant-mcp-engine.eyes.path'). Allowed only to the administrator of an
 * assistant whose avatar has the viewer named in the forwarded path.
 */
class ViewerEyesAuthController
{
    public function __invoke(Request $request, ViewerEyes $eyes): Response
    {
        $path = rtrim((string) config('assistant-mcp-engine.eyes.path'), '/');
        $uri = (string) parse_url((string) $request->header('X-Forwarded-Uri'), PHP_URL_PATH);
        $user = $request->user();

        if ($user === null || ! preg_match('#^'.preg_quote($path, '#').'/v/([A-Za-z0-9_-]+)/#', $uri, $match) || str_contains($uri, '..')) {
            return response('', 403);
        }

        $allowed = AssistantAvatar::query()
            ->whereHas('assistant', fn ($query) => $query->administeredBy($user))
            ->get()
            ->contains(fn (AssistantAvatar $avatar): bool => ($eyes->viewerFor($avatar)['id'] ?? null) === $match[1]);

        return response('', $allowed ? 204 : 403);
    }
}
