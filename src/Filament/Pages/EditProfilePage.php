<?php

namespace Magicoli\AssistantMcpEngine\Filament\Pages;

use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Joaopaulolndev\FilamentEditProfile\Pages\EditProfilePage as BaseEditProfilePage;

class EditProfilePage extends BaseEditProfilePage
{
    /**
     * A profile URL the current user can open. The plugin registers this page on every panel, and a tenant
     * panel's route (app/{tenant}/edit-profile) cannot be built from tenant-less pages (the login screen,
     * /app/new): so the current panel's URL when it is buildable, otherwise the public panel's, which has
     * no tenant segment. The profile belongs to the user, not to an assistant.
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
