<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Widgets;

use Filament\Facades\Filament;
use Filament\Widgets\Widget;
use Magicoli\AssistantMcpEngine\Models\Assistant;

/**
 * The App panel's own replacement for Filament's stock AccountWidget (see AppPanelProvider) —
 * the tenant's own identity on its dashboard, not the signed-in user's. The user already has
 * their own account details reachable from the user menu; this panel is the Assistant's
 * workspace, so its dashboard leads with the Assistant. Also carries the "connect an AI
 * client" getting-started content (see Assistant::help(), the same data reachable through the
 * Help MCP tool) — no reason for a second, separate widget just for that (see twt-29).
 */
class AssistantWidget extends Widget
{
    // protected static ?int $sort = -3;

    protected static bool $isLazy = false;

    protected string $view = 'filament.app.widgets.assistant-widget';

    public static function canView(): bool
    {
        return Assistant::resolveFromTenant(Filament::getTenant()) !== null;
    }

    /** Always resolvable when canView() has already gated the widget onto the page. */
    public function getAssistant(): Assistant
    {
        return Assistant::resolveFromTenant(Filament::getTenant());
    }
}
