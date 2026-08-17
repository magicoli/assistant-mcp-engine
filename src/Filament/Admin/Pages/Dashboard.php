<?php

namespace Magicoli\AssistantMcpEngine\Filament\Admin\Pages;

use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Panel;

class Dashboard extends BaseDashboard
{
    /**
     * Get the URL to this page, ensuring it's not tenant-scoped.
     * The admin dashboard is a global page accessible to all admins.
     */
    public static function getRoutePath(Panel $panel): string
    {
        return '/admin';
    }

    /**
     * Get the route name for this page.
     */
    public static function getRouteName(?Panel $panel = null): string
    {
        return 'filament.admin.pages.dashboard';
    }
}
