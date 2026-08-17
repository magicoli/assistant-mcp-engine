<?php

namespace Magicoli\AssistantMcpEngine\Http\Middleware;

use Filament\Http\Middleware\Authenticate;

/**
 * Sends unauthenticated visitors to the one login page, /login, rather than a login page of the
 * panel they happened to reach.
 *
 * A panel-specific login is a trap for anyone who does not belong to that panel: signing in at
 * /admin/login with perfectly valid credentials was refused outright for a user who is not an
 * administrator, and /app/login landed on a 404 for one with no assistant yet — observed with
 * two accounts that were neither administrators nor assistant members. The account is fine;
 * only the door was wrong. One login page cannot be the wrong one, and where the user goes
 * afterwards is then decided by LoginResponse, which knows what they can actually reach.
 */
class RedirectToPublicLogin extends Authenticate
{
    protected function redirectTo($request): ?string
    {
        return url('/login');
    }
}
