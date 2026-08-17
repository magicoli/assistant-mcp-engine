<?php

namespace Magicoli\AssistantMcpEngine\Filament\Plugins;

use Filament\Contracts\Plugin;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\View\View;

/**
 * A list of NavigationItem — the same arguments $panel->navigationItems() takes — rendered at a
 * render hook instead of inside the panel's own navigation. Two current uses:
 *
 * - The cross-panel Admin/Chat/New-assistant shortcuts (HasSharedPanelConfig), left at the
 *   default hook: right before the user menu, wherever it lives — top right when the panel has
 *   a topbar, above it in the sidebar otherwise.
 * - The app credit line and GitHub link at the bottom of the public panel
 *   (PublicPanelProvider), via ->renderHook(PanelsRenderHook::FOOTER).
 *
 * Deliberately not called "secondary navigation": Filament already documents that term for
 * navigation *inside* a page, which this is not.
 *
 * The view renders through Filament's own <x-filament-panels::sidebar.item> or ::topbar.item>
 * wherever this lands next to the user menu — the same components the main nav uses, so these
 * get sidebar-collapse tooltips, active-state highlighting and the exact visual language of the
 * panel's own navigation for free. At FOOTER it renders as a plain text/icon/link row instead: a
 * footer credit line is not part of the panel's collapsible navigation chrome, and Filament has
 * nothing to delegate that rendering to. The view already had to branch on where it landed
 * (sidebar vs topbar); the FOOTER branch is the same mechanism, one more case.
 *
 * No URL-required filtering, unlike NavigationManager's own pipeline for a panel's own
 * navigationItems() (`filled($item->getChildItems()) || filled($item->getUrl())`, see
 * FilamentManager::getNavigation()): that rule exists so the panel's own clickable navigation
 * never links nowhere — it is not a property every NavigationItem must have. The footer's app
 * name/version entry is deliberately label-only, and that is a legitimate use of NavigationItem,
 * not a special case this plugin needs to accommodate.
 */
class NavigationItemsPlugin implements Plugin
{
    /** @var array<int, NavigationItem> */
    protected array $items = [];

    protected string $renderHookName = PanelsRenderHook::USER_MENU_BEFORE;

    public static function make(): static
    {
        return app(static::class);
    }

    /** @param  array<int, NavigationItem>  $items */
    public function items(array $items): static
    {
        $this->items = $items;

        return $this;
    }

    public function renderHook(string $hookName): static
    {
        $this->renderHookName = $hookName;

        return $this;
    }

    /**
     * Keyed by the hook it targets, not a fixed string: two instances of this plugin sit on the
     * public panel at once (the shortcuts at USER_MENU_BEFORE, the footer at FOOTER), and
     * Filament stores plugins by getId() — see Panel::plugin(), `$this->plugins[$plugin->
     * getId()] = $plugin`. A fixed id would let the second registration silently replace the
     * first in that array, and only the survivor's boot() — hence its render hook — would ever
     * run.
     */
    public function getId(): string
    {
        return 'navigation-items-plugin:'.$this->renderHookName;
    }

    public function register(Panel $panel): void
    {
        //
    }

    public function boot(Panel $panel): void
    {
        FilamentView::registerRenderHook(
            $this->renderHookName,
            fn (): ?View => ($items = $this->visibleItems())
                ? view('filament.components.navigation-items', [
                    'items' => $items,
                    'hookName' => $this->renderHookName,
                ])
                : null,
        );
    }

    /**
     * Resolved per render, not once at registration: every item's label, URL and visibility is a
     * closure reading the current user and tenant, and this plugin is configured once for a
     * panel that then serves every request. Filtering by isVisible() mirrors what
     * NavigationManager itself does before a NavigationGroup/item component ever sees an item —
     * see FilamentManager::getNavigation().
     *
     * @return array<int, NavigationItem>
     */
    private function visibleItems(): array
    {
        return collect($this->items)
            ->filter(fn (NavigationItem $item): bool => $item->isVisible())
            ->values()
            ->all();
    }
}
