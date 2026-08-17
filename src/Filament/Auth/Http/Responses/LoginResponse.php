<?php

namespace Magicoli\AssistantMcpEngine\Filament\Auth\Http\Responses;

use Filament\Auth\Http\Responses\Contracts\LoginResponse as Responsable;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Livewire\Features\SupportRedirects\Redirector;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;

/**
 * The default LoginResponse sends everyone to Filament::getUrl() — the main panel's home ('/'),
 * a marketing/pitch page. What every user actually wants after logging in is their tenant, so
 * send them to the tenant panel's own root (`filament.tenant.tenant`) instead: that route
 * resolves and redirects to the user's default tenant (see User::getDefaultTenant()).
 *
 * A user with no tenant to land on (a pure administrator, or a freshly created account before
 * any tenant exists) has nothing for that route to resolve — fall back to the admin panel for
 * admins, or the plain Laravel dashboard placeholder otherwise. {@see SafeDestination} owns this
 * per-user fallback (shared with {@see LogoutResponse} and the redirect-landed-on-a-404 safety
 * net in bootstrap/app.php).
 *
 * None of these branches use ->intended() on its own: `intended()` blindly trusts whatever URL is
 * stored in the session, which can be a page THIS user has no access to. Logout properly
 * invalidates the session, but a stray request between logout and the next login — a stale
 * /admin tab still open, a browser back button — can repopulate `url.intended` in the fresh
 * session before a totally different, non-admin user finishes logging in right after — observed
 * by signing out of an administrator account, back in as an assistant owner, and landing on
 * /admin with a 403. Every branch below verifies the stored intended URL's PREFIX is one this
 * specific user can plausibly reach before ever honoring it — a coarse, cheap first pass, not the
 * full guarantee: {@see SafeDestination::markTransition()} backs it up with the generic net.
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
     * The session's stored intended URL, but only if this user can actually reach it.
     *
     * Does the whole triage itself, signed in or not, so the caller never has to branch — an
     * earlier version returned an undefined variable on the guest path.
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
            // Tenant registration is the one /app page that exists precisely BECAUSE the user
            // has no tenant yet — demanding one here sent them away from the very form they
            // came to fill in — observed by signing in from /app/new and landing on the home
            // page. Asked of the panel rather than hardcoded, so renaming the route or its
            // slug can't silently reintroduce it.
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
