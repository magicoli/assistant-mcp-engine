<?php

namespace Magicoli\AssistantMcpEngine\Filament\Auth\Http\Responses;

use Filament\Auth\Http\Responses\Contracts\LoginResponse as Responsable;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Livewire\Features\SupportRedirects\Redirector;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;

/**
 * Sends every user to their tenant panel's root (`filament.tenant.tenant`), which redirects to the
 * user's default tenant (see User::getDefaultTenant()), instead of Filament's default, the main
 * panel's home page.
 *
 * A user with no tenant (a pure administrator, a fresh account) goes to the admin panel when
 * administrator, else to the plain Laravel dashboard placeholder: {@see SafeDestination} owns that
 * per-user fallback, shared with {@see LogoutResponse} and the 404 safety net in bootstrap/app.php.
 *
 * No branch uses ->intended() alone, since the session may hold a URL this user cannot access (a
 * stale tab, the back button after a logout). Each one checks that the intended URL's prefix is one
 * this user can reach, a coarse first pass backed by {@see SafeDestination::markTransition()}.
 */
class LoginResponse implements Responsable
{
    public function toResponse($request): RedirectResponse|Redirector
    {
        SafeDestination::markTransition();

        $user = Filament::auth()->user();

        return redirect($this->safeIntendedUrl($user) ?? SafeDestination::forUser($user));
    }

    /**
     * The session's stored intended URL, but only if this user can reach it. Does the whole triage itself,
     * signed in or not, so the caller never branches.
     */
    private function safeIntendedUrl(?AssistantUser $user): ?string
    {
        $intended = session('url.intended');

        // No account: everything below sits behind a panel, so none of it is reachable.
        if (! $user || ! $intended) {
            return null;
        }

        $path = (string) parse_url($intended, PHP_URL_PATH);

        if (str_starts_with($path, '/admin')) {
            return $user->canAccessPanel(Filament::getPanel('admin')) ? $intended : null;
        }

        if (str_starts_with($path, '/app')) {
            // Tenant registration is the one /app page that exists because the user has no tenant yet: it must
            // not demand one. Asked of the panel rather than hardcoded, so renaming the route cannot reintroduce
            // the problem.
            if ($this->isTenantRegistrationPath($path)) {
                return $intended;
            }

            return Filament::getUserDefaultTenant($user) ? $intended : null;
        }

        // Main panel / non-panel routes: open to any authenticated user.
        return $intended;
    }

    private function isTenantRegistrationPath(string $path): bool
    {
        $url = Filament::getPanel('app')->getTenantRegistrationUrl();

        return filled($url) && $path === (string) parse_url($url, PHP_URL_PATH);
    }
}
