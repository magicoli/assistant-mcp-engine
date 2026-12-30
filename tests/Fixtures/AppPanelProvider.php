<?php

namespace Magicoli\AssistantMcpEngine\Tests\Fixtures;

use Filament\Panel;
use Filament\PanelProvider;
use Magicoli\AssistantMcpEngine\Filament\App\Pages\Tenancy\EditAssistantProfile;
use Magicoli\AssistantMcpEngine\Filament\App\Pages\Viewer;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Avatars\AvatarResource;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Roles\RoleResource;
use Magicoli\AssistantMcpEngine\Models\Assistant;

/**
 * The host app's App panel, reduced to what the tests reach: Assistant tenancy and the engine
 * resources under test.
 */
class AppPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('app')
            ->path('app')
            ->default()
            ->tenant(Assistant::class, slugAttribute: 'slug')
            ->tenantProfile(EditAssistantProfile::class)
            ->navigationItems([EditAssistantProfile::navigation()])
            ->resources([
                AvatarResource::class,
                RoleResource::class,
            ])
            ->pages([
                Viewer::class,
            ]);
    }
}
