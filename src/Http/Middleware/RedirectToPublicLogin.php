<?php

namespace Magicoli\AssistantMcpEngine\Http\Middleware;

use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;

/**
 * Sends unauthenticated visitors to the one login page, /login, rather than the login page of the
 * panel they reached: a panel-specific login refuses valid credentials from a user who does not
 * belong to that panel (a non-administrator at /admin/login, a user with no assistant at /app/login).
 * LoginResponse then decides where the user goes.
 */
class RedirectToPublicLogin extends Authenticate
{
    protected function redirectTo($request): ?string
    {
        return static::loginUrl();
    }

    /**
     * The one login page, declared by the public panel. Also where routes outside the panels
     * (OAuth authorization, MCP) send their guests.
     */
    public static function loginUrl(): string
    {
        return Filament::getPanel('public')->getLoginUrl();
    }
}
