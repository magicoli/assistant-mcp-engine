<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Widgets;

use Filament\Facades\Filament;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;
use Laravel\Mcp\Server\Tool;
use Magicoli\AssistantMcpEngine\Mcp\ToolGroup;
use Magicoli\AssistantMcpEngine\Mcp\ToolRegistry;
use Magicoli\AssistantMcpEngine\Models\Assistant;

/**
 * Displays the available MCP tools for this server on both the App and Admin
 * dashboards, grouped, with a disabled tool fully hidden and an enabled-but-inactive
 * group shown with one explanatory message + config link instead of a list.
 *
 * "Disabled" and "inactive" are deliberately checked separately, not via the combined
 * isEnabled() (App\Concerns\HasDependency: isEnabled() = isActive() && $enabled — an
 * inactive tool is already not-enabled by that formula, so isEnabled() alone can't tell
 * "explicitly turned off" apart from "on, but its dependency isn't met" — the two things
 * this widget needs to render differently). $enabled is read directly for the "hide
 * entirely" case; isActive()/unmetReason() (dependency-only, ignoring $enabled) for the
 * "show inactive" case.
 *
 * Active state itself is checked strictly on the App panel (the signed-in user's own,
 * real, currently-usable tools) but loosely on Admin: the Admin dashboard isn't scoped
 * to any one Assistant, and the admin viewing it isn't necessarily a mail-account
 * holder themselves — it's a catalog of what the app can do, not a live status of what
 * this particular admin can do right now, so a mail dependency the admin's own account
 * doesn't happen to satisfy shouldn't hide the mail tools from that overview.
 */
class ToolsWidget extends Widget
{
    // protected static ?int $sort = -1;

    // Filament widgets lazy-load by default (a placeholder first, the real content fetched via
    // a follow-up Livewire request) — this list is cheap and has nothing to wait for, and a
    // lazy widget's real content never appears in a plain HTTP response at all (confirmed live:
    // AppDashboardTest saw the widget's own wrapper but none of its actual content).
    protected static bool $isLazy = false;

    protected string $view = 'filament.app.widgets.tools';

    /**
     * @var array<int, array{group: ToolGroup, active: bool, reason: string|null, tools: array<int, Tool>}>
     */
    protected array $groups = [];

    protected string $description = '';

    public function mount(): void
    {
        $tools = ToolRegistry::tools()->user(auth()->user())->assistant(Assistant::resolveFromTenant(Filament::getTenant()))->get();
        // config('assistant-mcp-engine.admin_panel_id'): the engine doesn't own the consuming
        // app's own panel provider classes (same reasoning as general_settings_class) — the
        // consumer's admin panel id is compared as a plain string instead of importing its
        // concrete PanelProvider.
        $isAdmin = Filament::getCurrentPanel()?->getId() === config('assistant-mcp-engine.admin_panel_id', 'admin');
        $strict = ! $isAdmin;

        // "What this assistant can currently do" presupposes one assistant in scope —
        // true on the App dashboard, not on Admin's tool catalog (see the class
        // docblock on why Admin's own active-state check is loose for the same reason).
        $this->description = __($isAdmin ? 'tools.widget.admin_description' : 'tools.widget.description');

        $this->groups = collect($tools)
            ->filter(fn (Tool $tool): bool => $tool->enabled)
            ->groupBy(fn (Tool $tool) => $tool->group()->value)
            // Active state and the visible tool list are computed per-tool, not
            // assumed uniform across the group: every Mail tool shares one identical
            // condition (so this reduces to the old per-group behavior there), but
            // AssistantSkill's create_skill is deliberately ungated while get_skill/update_skill
            // aren't — a group can have some active tools and some inactive ones.
            ->map(function (Collection $tools) use ($strict): array {
                $activeTools = $tools->filter(fn (Tool $tool): bool => $tool->isActive($strict));

                return [
                    'group' => $tools->first()->group(),
                    'active' => $activeTools->isNotEmpty(),
                    // Only shown when nothing in the group is active — a reason that
                    // explains why one tool is unavailable shouldn't be paired with a
                    // list that already shows others that work fine.
                    'reason' => $activeTools->isEmpty() ? $tools->first()->unmetReason() : null,
                    'tools' => $activeTools->values()->all(),
                ];
            })
            ->values()
            ->all();
    }
}
