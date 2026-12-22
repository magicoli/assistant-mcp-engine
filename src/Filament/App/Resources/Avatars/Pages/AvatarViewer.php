<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\Avatars\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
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
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Avatars\AvatarResource;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;
use Magicoli\AssistantMcpEngine\Support\ViewerEyes;

/**
 * The viewer of an avatar: what it sees, live, the HUD's commands and the kiosk screens. Only
 * for an avatar that has a viewer, and only for the assistant's administrator.
 */
class AvatarViewer extends Page
{
    use InteractsWithRecord;

    protected static string $resource = AvatarResource::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-eye-line';

    protected Width|string|null $maxContentWidth = Width::Full;

    /** The live view takes the viewer's mouse and keyboard. */
    public bool $control = false;

    /** @var array<string, int> The next command of each toggle, by button id. */
    public array $turns = [];

    /** @var array<string, array{viewer: ?string, on: bool}> */
    public array $kiosk = [];

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        abort_unless(static::canAccess(['record' => $this->record]), 404);

        foreach ($this->eyes()->kiosks() as $kiosk) {
            $this->kiosk[$kiosk['id']] = $this->eyes()->shown($kiosk['id']);
        }
    }

    public static function canAccess(array $parameters = []): bool
    {
        $record = $parameters['record'] ?? null;
        $user = auth()->user();

        return $record instanceof AssistantAvatar
            && $user !== null
            && $record->assistant?->isAdministeredBy($user)
            && app(ViewerEyes::class)->viewerFor($record) !== null;
    }

    public static function getNavigationLabel(): string
    {
        return __('avatars.viewer.navigation');
    }

    public function getTitle(): string|Htmlable
    {
        return __('avatars.viewer.title', ['name' => $this->record->full_name]);
    }

    /** @return array<string, string> */
    public function getBreadcrumbs(): array
    {
        return [];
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

    public function kioskForm(Schema $schema): Schema
    {
        $viewers = collect($this->eyes()->viewers())->pluck('name', 'id')->all();

        return $schema
            ->statePath('kiosk')
            ->components(collect($this->eyes()->kiosks())->map(fn (array $kiosk): Section => Section::make(__('avatars.viewer.kiosk', ['name' => $kiosk['name']]))
                ->compact()
                ->schema([
                    Select::make("{$kiosk['id']}.viewer")
                        ->label(__('avatars.viewer.kiosk_shows'))
                        ->options($viewers)
                        ->selectablePlaceholder(false)
                        ->live()
                        ->afterStateUpdated(fn (?string $state) => $state && $this->notify($this->eyes()->show($kiosk['id'], $state), __('avatars.viewer.kiosk_saved'))),
                    Toggle::make("{$kiosk['id']}.on")
                        ->label(__('avatars.viewer.kiosk_on'))
                        ->live()
                        ->afterStateUpdated(fn (bool $state) => $this->notify($this->eyes()->power($kiosk['id'], $state), __('avatars.viewer.kiosk_saved'))),
                ]))->all());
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

                $this->notify($this->eyes()->say($this->viewer()['id'], $command), __('avatars.viewer.sent', ['label' => $this->label($button['label'])]));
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
        if (! ($this->viewer()['self'] ?? false)) {
            return $this->eyes()->commands();
        }

        return collect($this->eyes()->commands())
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
        $base = rtrim((string) config('assistant-mcp-engine.eyes.path'), '/').'/v/'.rawurlencode($this->viewer()['id']).'/';

        return $base.'vnc.html?'.http_build_query([
            'path' => ltrim($base, '/').'websockify',
            'autoconnect' => 1,
            'resize' => 'scale',
            'reconnect' => 1,
            'view_only' => $this->control ? 0 : 1,
        ]);
    }

    /** @return array{id: string, name: string, who: string, self?: bool} */
    private function viewer(): array
    {
        return $this->eyes()->viewerFor($this->record);
    }

    private function eyes(): ViewerEyes
    {
        return app(ViewerEyes::class);
    }
}
