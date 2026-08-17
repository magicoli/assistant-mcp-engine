<?php

use Magicoli\AssistantMcpEngine\Mcp\Servers\PersonalAssistantServer;
use Laravel\Mcp\Facades\Mcp;

// {assistant} (a slug, resolved in PersonalAssistantServer::boot()) is what makes this reach a
// specific tenant's own data instead of one shared, anonymous server. auth:sanctum,api tries a
// bearer personal access token first (Edit Profile's "API tokens" section, or the mcp-remote
// bridge — see Assistant Profile), falling back to Passport's OAuth guard — no
// EnsureFrontendRequestsAreStateful middleware is registered anywhere in this app, so a browser
// session can never authenticate this route either way, only a real token.
Mcp::web('/mcp/{assistant}/personal-assistant', PersonalAssistantServer::class)
    ->middleware('auth:sanctum,api');

// Discovery (.well-known/oauth-protected-resource, .well-known/oauth-authorization-server) and
// dynamic client registration (oauth/register) — any MCP-spec-compliant client can register
// itself, no fixed client list to maintain. Grants the connecting token the mcp:use scope
// automatically (Registrar::ensureMcpScope()). Passport's own routes (oauth/authorize,
// oauth/token — see AuthorizationController) are registered separately, by Passport itself, via
// install:api --passport.
Mcp::oauthRoutes();

// For an external client that spawns its own subprocess (Claude Desktop's "command" style
// config, the MCP Inspector) — not for the in-app agent. PersonalAssistant::tools() bridges
// over Mcp::web() above instead: it tried this stdio path first, and spawning a subprocess
// from inside a real web request (PHP-FPM) hung until it timed out, a problem a client-spawned
// process never has since nothing web-serving is involved.
Mcp::local('personal-assistant', PersonalAssistantServer::class);
