<?php

namespace Magicoli\AssistantMcpEngine\Filament\Auth\Http\Responses;

use Filament\Facades\Filament;
use Illuminate\Support\Facades\Session;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;

/**
 * Where a login/logout redirect should land — and the generic safety net that catches it landing
 * somewhere that turns out to be a dead end.
 *
 * Regression seen twice in one day: a 404 straight after signing in, then another straight after
 * signing OUT, both landing on a tenant-scoped page plainly unreachable while anonymous.
 * {@see LoginResponse}'s own pre-check (`safeIntendedUrl()`) only verifies a URL's PREFIX
 * (`/admin`, `/app`) against a coarse "does this user have ANY tenant" test — it cannot know
 * whether the SPECIFIC page underneath that prefix is actually reachable (a tenant the user has
 * since lost access to, a page gated by a narrower policy, a slug that no longer resolves for
 * this session). The filter has to be generic: judged by the RESULT rather than by enumerating
 * predefined scenarios — so this doesn't try to list more prefixes; it marks the ONE request
 * right after a
 * login/logout redirect, and {@see bootstrap/app.php}'s exception handler catches a 403/404 on
 * THAT specific request and redirects here instead of rendering the error, whatever page it was.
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

        // if ($user) {
        //     return route('dashboard');
        // }

        return '/';
    }

    /**
     * Marks the NEXT request as "immediately follows a login/logout redirect" — a one-shot flag
     * (Laravel's flash session data survives exactly one subsequent request), so it only ever
     * covers the page the redirect itself lands on, never a later, unrelated 404 from the user
     * genuinely mistyping a URL or following a stale link minutes later.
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
