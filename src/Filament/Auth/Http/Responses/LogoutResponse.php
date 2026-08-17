<?php

namespace Magicoli\AssistantMcpEngine\Filament\Auth\Http\Responses;

use Filament\Auth\Http\Responses\Contracts\LogoutResponse as Responsable;
use Illuminate\Http\RedirectResponse;
use Livewire\Features\SupportRedirects\Redirector;

/**
 * The default LogoutResponse sends everyone back to Filament::getUrl() for whichever panel the
 * logout request happened on — for the tenant panel, that can resolve to wherever the
 * user JUST WAS, tenant slug included, which is exactly what a now-anonymous visitor can no
 * longer reach.
 */
class LogoutResponse implements Responsable
{
    public function toResponse($request): RedirectResponse|Redirector
    {
        SafeDestination::markTransition();

        return redirect(SafeDestination::forUser(null));
    }
}
