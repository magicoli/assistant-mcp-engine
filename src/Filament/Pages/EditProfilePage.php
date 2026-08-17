<?php

namespace Magicoli\AssistantMcpEngine\Filament\Pages;

use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Joaopaulolndev\FilamentEditProfile\Pages\EditProfilePage as BaseEditProfilePage;

class EditProfilePage extends BaseEditProfilePage
{
    /**
     * A profile URL the CURRENT user can actually open.
     *
     * The plugin registers this page on every panel, so its route is whatever the current panel
     * makes of it — and on a panel with tenancy that is app/{tenant}/edit-profile, which cannot
     * be built at all from the panel's own tenant-less pages (the login screen, /app/new). That
     * crash is why this override exists.
     *
     * It used to answer a fixed admin-panel route, which only moved the problem: the admin panel
     * turns away anyone who is not an administrator, so a regular user following the link got a
     * 403 instead of their profile.
     *
     * So: the current panel when its URL is buildable, and otherwise the public panel, whose
     * copy carries no tenant segment and is open to any signed-in user. The profile belongs to
     * the user, not to an assistant, so every panel's copy is the same page for the same person.
     */
    public static function getUrl(
        array $parameters = [],
        bool $isAbsolute = true,
        ?string $panel = null,
        ?Model $tenant = null,
        bool $shouldGuessMissingParameters = false,
        ?string $configuration = null,
    ): string {
        $currentPanel = filled($panel) ? Filament::getPanel($panel) : Filament::getCurrentOrDefaultPanel();

        if ($currentPanel?->hasTenancy() && ! ($tenant ?? Filament::getTenant())) {
            $panel = 'public';
        }

        return parent::getUrl($parameters, $isAbsolute, $panel, $tenant, $shouldGuessMissingParameters, $configuration);
    }
}
