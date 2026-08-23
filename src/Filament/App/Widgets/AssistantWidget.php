<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Widgets;

use Filament\Widgets\Widget;
use Magicoli\AssistantMcpEngine\Models\Assistant;

/**
 * The App panel's own replacement for Filament's stock AccountWidget (see AppPanelProvider) —
 * the Assistant's own identity on its dashboard (the current tenant's, or the signed-in user's
 * own, depending on config('assistant-mcp-engine.resolve_assistant_by') - see Assistant::
 * current()), never a second, separate account panel: the user already has their own account
 * details reachable from the user menu. Also carries the "connect an AI client" getting-started
 * content (see Assistant::help(), the same data reachable through the Help MCP tool) — no
 * reason for a second, separate widget just for that (see twt-29).
 */
class AssistantWidget extends Widget
{
    // protected static ?int $sort = -3;

    protected static bool $isLazy = false;

    protected string $view = 'filament.app.widgets.assistant-widget';

    public static function canView(): bool
    {
        return Assistant::current() !== null;
    }

    /** Always resolvable when canView() has already gated the widget onto the page. */
    public function getAssistant(): Assistant
    {
        return Assistant::current();
    }
}
