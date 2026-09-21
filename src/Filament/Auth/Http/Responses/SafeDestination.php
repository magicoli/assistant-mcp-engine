<?php

namespace Magicoli\AssistantMcpEngine\Filament\Auth\Http\Responses;

use Filament\Facades\Filament;
use Illuminate\Support\Facades\Session;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;

/**
 * Where a login or logout redirect lands, plus the generic net that catches it landing on a dead end.
 * LoginResponse's pre-check only verifies a URL's prefix (/admin, /app), not whether the page under it
 * is reachable (a lost tenant, a narrower policy). So the one request following a login or logout
 * redirect is marked, and the exception handler of {@see bootstrap/app.php} redirects here on a 403 or
 * 404 for that request instead of rendering the error.
 */
class SafeDestination
{
    private const SESSION_KEY = 'auth_transition_pending';

    /** The URL a login/logout redirect should send this user to. */
    public static function forUser(?AssistantUser $user): string
    {
        if (! Filament::auth()->check()) {
            return '/';
        }

        if ($user && Filament::getUserDefaultTenant($user)) {
            return route('filament.app.tenant');
        }

        if ($user?->isAdmin()) {
            return route('filament.admin.pages.dashboard');
        }

        return '/';
    }

    /**
     * Marks the NEXT request as following a login/logout redirect. A flash flag lives for exactly one
     * request, so it covers the page the redirect lands on, never a later 404 from a mistyped URL.
     */
    public static function markTransition(): void
    {
        Session::flash(self::SESSION_KEY, true);
    }

    /** Consumes the flag — true at most once, for the single request right after a redirect. */
    public static function consumeTransition(): bool
    {
        return (bool) Session::pull(self::SESSION_KEY, false);
    }
}
