<?php

namespace Magicoli\AssistantMcpEngine\Filament\Auth\Http\Responses;

use Filament\Auth\Http\Responses\Contracts\RegistrationResponse as Responsable;
use Illuminate\Http\RedirectResponse;
use Livewire\Features\SupportRedirects\Redirector;

/**
 * Same reasoning as App\Http\Responses\Auth\LoginResponse: a freshly registered user's first
 * app was just created for them — send them straight to it, not the marketing homepage.
 */
class RegistrationResponse implements Responsable
{
    public function toResponse($request): RedirectResponse|Redirector
    {
        return redirect()->intended(route('filament.app.tenant'));
    }
}
