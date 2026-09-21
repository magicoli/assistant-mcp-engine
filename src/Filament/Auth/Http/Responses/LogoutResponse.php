<?php

namespace Magicoli\AssistantMcpEngine\Filament\Auth\Http\Responses;

use Filament\Auth\Http\Responses\Contracts\LogoutResponse as Responsable;
use Illuminate\Http\RedirectResponse;
use Livewire\Features\SupportRedirects\Redirector;

/**
 * The default LogoutResponse can resolve to the tenant page the user just left, which an anonymous
 * visitor cannot reach.
 */
class LogoutResponse implements Responsable
{
    public function toResponse($request): RedirectResponse|Redirector
    {
        SafeDestination::markTransition();

        return redirect(SafeDestination::forUser(null));
    }
}
