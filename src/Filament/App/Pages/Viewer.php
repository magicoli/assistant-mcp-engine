<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Toggle;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Flex;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Url;
use Magicoli\AssistantMcpEngine\Support\ViewerEyes;

/**
 * The viewers of the user's bots, whatever the assistant: the list as tabs, then the one
 * chosen, live, with its HUD's commands and whether the kiosk screens show it.
 */
class Viewer extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'ri-eye-line';

    protected static ?int $navigationSort = 1;

    protected Width|string|null $maxContentWidth = Width::Full;

    /** Tabs above, so the live view keeps the page's width. */
    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    /** The id of the viewer shown, from the eyes host's list. */
    #[Url]
    public ?string $viewer = null;

    /** The live view takes the viewer's mouse and keyboard. */
    public bool $control = false;

    /** @var array<string, int> The next command of each toggle, by button id. */
    public array $turns = [];

    /** @var array<string, bool> Whether each kiosk screen shows this viewer, by kiosk id. */
    public array $kiosk = [];

    public function mount(): void
    {
        $this->viewer ??= static::viewers()[0]['id'] ?? null;

        abort_unless($this->current() !== null, 404);

        foreach ($this->eyes()->kiosks() as $kiosk) {
            $shown = $this->eyes()->shown($kiosk['id']);
            $this->kiosk[$kiosk['id']] = $shown['on'] && $shown['viewer'] !== null && $shown['viewer'] === $this->eyes()->hostViewer((string) $this->viewer);
        }
    }

    public static function canAccess(): bool
    {
        return static::viewers() !== [];
    }

    public static function getNavigationGroup(): string
    {
        return __('avatars.nav_group');
    }

    public static function getNavigationLabel(): string
    {
        return __('avatars.viewer.navigation');
    }

    public function getTitle(): string|Htmlable
    {
        return __('avatars.viewer.title', ['name' => $this->current()['name'] ?? '']);
    }

    /** @return array<NavigationItem> */
    public function getSubNavigation(): array
    {
        return collect(static::viewers())->map(fn (array $viewer, int $index): NavigationItem => NavigationItem::make($viewer['name'])
            ->icon('ri-eye-line')
            ->sort($index)
            ->isActiveWhen(fn (): bool => $viewer['id'] === $this->viewer)
            ->url(static::getUrl(['viewer' => $viewer['id']])))->all();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('control')
                ->label(fn (): string => __($this->control ? 'avatars.viewer.give_control' : 'avatars.viewer.take_control'))
                ->icon(fn (): string => $this->control ? 'ri-eye-line' : 'ri-cursor-line')
                ->color(fn (): string => $this->control ? 'warning' : 'gray')
                ->action(fn () => $this->control = ! $this->control),
        ];
    }

    /** The live view as large as the screen allows, the commands in a narrow column beside it. */
    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Flex::make([
                View::make('filament.app.resources.avatars.viewer-live')
                    ->key('live')
                    ->viewData(fn (): array => ['src' => $this->liveUrl()])
                    ->grow(),
                Group::make([
                    Section::make(__('avatars.viewer.commands'))
                        ->compact()
                        ->schema(collect($this->commands())->map(fn (array $group, int $index): Actions => Actions::make(
                            collect($group['buttons'] ?? [])->map(fn (array $button): Action => $this->commandAction($button))->all()
                        )->key("commands_{$index}")->label(filled($group['title'] ?? null) ? $this->label($group['title']) : null))->all()),
                    EmbeddedSchema::make('kioskForm'),
                ])->grow(false)->extraAttributes(['class' => 'viewer-commands']),
            ])->from('lg'),
        ]);
    }

    /** One switch per kiosk screen: on, the screen shows this viewer; off, the screen goes off. */
    public function kioskForm(Schema $schema): Schema
    {
        return $schema
            ->statePath('kiosk')
            ->components([
                Section::make(__('avatars.viewer.kiosks'))
                    ->compact()
                    ->visible(fn (): bool => $this->eyes()->hostViewer((string) $this->viewer) !== null && $this->eyes()->kiosks() !== [])
                    ->schema(collect($this->eyes()->kiosks())->map(fn (array $kiosk): Toggle => Toggle::make($kiosk['id'])
                        ->label(__('avatars.viewer.kiosk_shows', ['name' => $kiosk['name']]))
                        ->live()
                        ->afterStateUpdated(fn (bool $state) => $this->notify(
                            ($state ? $this->eyes()->show($kiosk['id'], (string) $this->eyes()->hostViewer((string) $this->viewer)) : null) ?? $this->eyes()->power($kiosk['id'], $state),
                            __('avatars.viewer.kiosk_saved'),
                        )))->all()),
            ]);
    }

    /** @param array<string, mixed> $button */
    private function commandAction(array $button): Action
    {
        $id = (string) $button['id'];
        $toggle = $button['toggle'] ?? null;

        return Action::make("command_{$id}")
            ->label($this->label($button['label']))
            ->size(Size::Small)
            ->color(fn (): string => $toggle && ($this->turns[$id] ?? 0) === 1 ? 'primary' : 'gray')
            ->action(function () use ($id, $toggle, $button): void {
                $command = $toggle ? $toggle[$this->turns[$id] ?? 0] : $button['command'];

                if ($toggle) {
                    $this->turns[$id] = (($this->turns[$id] ?? 0) + 1) % count($toggle);
                }

                $this->notify($this->eyes()->say($this->viewer, $command), __('avatars.viewer.sent', ['label' => $this->label($button['label'])]));
            });
    }

    /**
     * The HUD's command groups. A viewer that is the avatar's own (self, no HUD) carries out only the
     * buttons marked self; a group left empty is dropped.
     *
     * @return list<array<string, mixed>>
     */
    private function commands(): array
    {
        $commands = $this->eyes()->commandsFor((string) $this->viewer);

        if (! ($this->current()['self'] ?? false)) {
            return $commands;
        }

        return collect($commands)
            ->map(fn (array $group): array => [...$group, 'buttons' => array_values(array_filter($group['buttons'] ?? [], fn (array $button): bool => (bool) ($button['self'] ?? false)))])
            ->filter(fn (array $group): bool => $group['buttons'] !== [])
            ->values()
            ->all();
    }

    private function notify(?string $error, string $done): void
    {
        $error === null
            ? Notification::make()->title($done)->success()->send()
            : Notification::make()->title(__('avatars.viewer.failed', ['error' => $error]))->danger()->send();
    }

    /** @param string|array<string, string> $label */
    private function label(string|array $label): string
    {
        return is_string($label) ? $label : ($label[app()->getLocale()] ?? $label['en'] ?? reset($label));
    }

    /** The noVNC page of the viewer, served to the browser by the web server once PamCP allows it. */
    private function liveUrl(): string
    {
        $base = rtrim((string) config('assistant-mcp-engine.eyes.path'), '/').'/v/'.rawurlencode((string) $this->viewer).'/';

        return $base.'vnc.html?'.http_build_query([
            'path' => ltrim($base, '/').'websockify',
            'autoconnect' => 1,
            'resize' => 'scale',
            'reconnect' => 1,
            'view_only' => $this->control ? 0 : 1,
        ]);
    }

    /** @return array{id: string, name: string, who: string, self?: bool}|null */
    private function current(): ?array
    {
        return collect(static::viewers())->firstWhere('id', $this->viewer);
    }

    /** @return list<array{id: string, name: string, who: string, self?: bool}> */
    private static function viewers(): array
    {
        $user = auth()->user();

        return $user ? app(ViewerEyes::class)->viewersFor($user) : [];
    }

    private function eyes(): ViewerEyes
    {
        return app(ViewerEyes::class);
    }
}
