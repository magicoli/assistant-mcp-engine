<?php

namespace Magicoli\AssistantMcpEngine\Filament\Plugins;

use Filament\Contracts\Plugin;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\View\View;

/**
 * A list of NavigationItem (the arguments $panel->navigationItems() takes) rendered at a render hook
 * instead of inside the panel's navigation: the cross-panel Admin/Chat/New-assistant shortcuts
 * (HasSharedPanelConfig) at the default hook, right before the user menu, and the credit line and
 * GitHub link in the public panel's footer (PublicPanelProvider, FOOTER hook).
 *
 * The view renders through Filament's sidebar.item or topbar.item components, so items get the
 * tooltips and active state of the main navigation; at FOOTER it renders a plain text/icon/link row.
 * There is no URL-required filtering: a label-only entry, like the footer's app name and version, is
 * legitimate.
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
     * Keyed by the hook it targets: two instances sit on the public panel (USER_MENU_BEFORE and FOOTER),
     * and Filament stores plugins by getId(), so a fixed id would let the second registration replace the
     * first.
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
     * Resolved per render, not at registration: every item's label, URL and visibility is a closure
     * reading the current user and tenant. Filters by isVisible(), as NavigationManager does (see
     * FilamentManager::getNavigation()).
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
