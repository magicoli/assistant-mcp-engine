<?php

use Magicoli\AssistantMcpEngine\Mcp\Servers\PersonalAssistantServer;
use Laravel\Mcp\Facades\Mcp;

// {assistant} (a slug, resolved in PersonalAssistantServer::boot()) scopes the server to one tenant's
// data. auth:sanctum,api tries a bearer personal access token first (Edit Profile's "API tokens", or
// the mcp-remote bridge), then Passport's OAuth guard. A browser session never authenticates here,
// only a token.
Mcp::web('/mcp/{assistant}/personal-assistant', PersonalAssistantServer::class)
    ->middleware('auth:sanctum,api');

// Discovery (.well-known/oauth-protected-resource, .well-known/oauth-authorization-server) and dynamic
// client registration (oauth/register): any MCP-compliant client can register itself and gets the
// mcp:use scope (Registrar::ensureMcpScope()). Passport registers its own routes (oauth/authorize,
// oauth/token) through install:api --passport.
Mcp::oauthRoutes();

// For an external client that spawns its own subprocess (Claude Desktop's "command" style
// config, the MCP Inspector) — not for the in-app agent. PersonalAssistant::tools() bridges
// over Mcp::web() above instead: it tried this stdio path first, and spawning a subprocess
// from inside a real web request (PHP-FPM) hung until it timed out, a problem a client-spawned
// process never has since nothing web-serving is involved.
Mcp::local('personal-assistant', PersonalAssistantServer::class);
