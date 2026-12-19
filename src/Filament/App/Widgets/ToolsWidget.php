<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Widgets;

use Filament\Facades\Filament;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;
use Laravel\Mcp\Server\Tool;
use Magicoli\AssistantMcpEngine\Contracts\AssistantToolGroup;
use Magicoli\AssistantMcpEngine\Mcp\ToolRegistry;
use Magicoli\AssistantMcpEngine\Models\Assistant;

/**
 * The available MCP tools on the App and Admin dashboards, grouped: a disabled tool is hidden, and an
 * enabled-but-inactive group shows one explanatory message and a config link instead of its list.
 *
 * $enabled and isActive()/unmetReason() are read separately rather than through isEnabled(), which
 * cannot tell "turned off" from "on, but its dependency is not met".
 *
 * The App panel checks the active state strictly (the signed-in user's own tools); the Admin panel
 * loosely, as a catalog of what the app can do, since the admin is not scoped to one Assistant nor
 * necessarily a mail-account holder.
 */
class ToolsWidget extends Widget
{
    // protected static ?int $sort = -1;

    // Not lazy: the list is cheap, and a lazy widget's content never appears in a plain HTTP response.
    protected static bool $isLazy = false;

    protected string $view = 'filament.app.widgets.tools';

    /**
     * @var array<int, array{group: AssistantToolGroup, active: bool, reason: string|null, tools: array<int, Tool>}>
     */
    protected array $groups = [];

    protected string $description = '';

    public function mount(): void
    {
        $tools = ToolRegistry::tools()->user(auth()->user())->assistant(Assistant::current())->get();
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
            // Active state and visible tools are computed per tool, not per group: create_memory is ungated
            // while get_memory and update_memory are not.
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
