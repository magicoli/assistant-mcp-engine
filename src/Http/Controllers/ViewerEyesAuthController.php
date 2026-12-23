<?php

namespace Magicoli\AssistantMcpEngine\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Magicoli\AssistantMcpEngine\Support\ViewerEyes;

/**
 * GET /eyes-auth: the web server's forward_auth for the browser's part of a viewer (live view,
 * pictures) under config('assistant-mcp-engine.eyes.path'). Allowed only to the administrator of an
 * assistant whose avatar has the viewer named in the forwarded path. For an announced viewer, the
 * X-Eyes-Upstream header gives the web server the host:port to proxy to.
 */
class ViewerEyesAuthController
{
    public function __invoke(Request $request, ViewerEyes $eyes): Response
    {
        $path = rtrim((string) config('assistant-mcp-engine.eyes.path'), '/');
        $uri = (string) parse_url((string) $request->header('X-Forwarded-Uri'), PHP_URL_PATH);
        $user = $request->user();

        $reason = match (true) {
            $user === null => 'signed out',
            ! preg_match('#^'.preg_quote($path, '#').'/v/([A-Za-z0-9_-]+)/#', $uri, $match) || str_contains($uri, '..') => 'not a viewer path',
            ! collect($eyes->viewersFor($user))->contains('id', $match[1]) => "not this user's viewer",
            default => null,
        };

        if ($reason !== null) {
            Log::error('The live view of a viewer was refused.', ['reason' => $reason, 'uri' => $uri, 'user' => $user?->getAuthIdentifier()]);

            return response('', 403);
        }

        $upstream = $eyes->upstream($match[1]);

        return $upstream === null ? response('', 204) : response('', 204, ['X-Eyes-Upstream' => $upstream]);
    }
}
