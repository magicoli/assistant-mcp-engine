<?php

namespace Magicoli\AssistantMcpEngine\Support;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;
use Magicoli\AssistantMcpEngine\Models\AssistantCamera;
use Throwable;

/**
 * The viewers that show what an avatar sees: those announced by their avatar's connector, wherever they
 * run, and those of the eyes host behind one token (config assistant-mcp-engine.eyes), which an
 * announced viewer of the same avatar replaces. Which avatars have one, their HUD commands, the commands
 * themselves and the eyes host's kiosk screens.
 */
class ViewerEyes
{
    public function enabled(): bool
    {
        return $this->token() !== null;
    }

    /** The prefix of an announced viewer's id, followed by its avatar's id. */
    public const ANNOUNCED = 'avatar-';

    /** The viewer id prefix of a shared camera. */
    public const CAMERA = 'camera-';

    /**
     * The viewer of this avatar, matched by its in-world name.
     *
     * @return array{id: string, name: string, who: string}|null
     */
    public function viewerFor(AssistantAvatar $avatar): ?array
    {
        $who = str_replace(' ', '-', $avatar->full_name);

        return collect($this->viewers())->first(fn (array $viewer): bool => strcasecmp($viewer['who'] ?? '', $who) === 0);
    }

    /**
     * The viewers this user may see and drive: every one for an app administrator, otherwise those of
     * the avatars of the assistants they administer and the cameras they own or those assistants use.
     *
     * @return list<array{id: string, name: string, who: string, self?: bool}>
     */
    public function viewersFor(AssistantUser $user): array
    {
        $viewers = $this->viewers();

        if (! $user->isAdmin()) {
            $ids = AssistantAvatar::query()
                ->whereHas('assistant', fn ($query) => $query->administeredBy($user))
                ->get()
                ->map(fn (AssistantAvatar $avatar): ?string => $this->viewerFor($avatar)['id'] ?? null)
                ->filter()
                ->all();
            $cameras = AssistantCamera::query()
                ->where(fn ($query) => $query->where('owner_id', $user->getAuthIdentifier())
                    ->orWhereHas('assistants', fn ($query) => $query->administeredBy($user)))
                ->pluck('id')
                ->map(fn (int $id): string => self::CAMERA.$id)
                ->all();
            $viewers = array_filter($viewers, fn (array $viewer): bool => in_array($viewer['id'] ?? null, [...$ids, ...$cameras], true));
        }

        return array_values($viewers);
    }

    /**
     * Every viewer: the announced ones first, then the eyes host's for the other avatars.
     *
     * @return array<int, array{id: string, name: string, who: string, self?: bool}>
     */
    public function viewers(): array
    {
        $announced = $this->announced();
        $taken = array_map(fn (array $viewer): string => strtolower($viewer['who']), $announced);

        return [...$announced, ...array_values(array_filter($this->list()['viewers'] ?? [], fn (array $viewer): bool => ! in_array(strtolower($viewer['who'] ?? ''), $taken, true)))];
    }

    /** The host:port of an announced viewer's live view, for the web server; null for the eyes host's. */
    public function upstream(string $viewer): ?string
    {
        return $this->announcedSource($viewer)?->viewer['live'] ?? null;
    }

    /**
     * The HUD command groups of a viewer: its own when announced, the eyes host's list otherwise.
     *
     * @return array<int, array{title: string|array<string, string>, buttons: array<int, array<string, mixed>>}>
     */
    public function commandsFor(string $viewer): array
    {
        $source = $this->announcedSource($viewer);

        return $source ? array_values((array) ($source->viewer['commands'] ?? [])) : $this->commands();
    }

    /**
     * The id the eyes host and its kiosk screens know a viewer by: its own for the eyes host's viewers, the
     * eyes host's entry of the same avatar for an announced one; null when the eyes host has none.
     */
    public function hostViewer(string $viewer): ?string
    {
        $source = $this->announcedSource($viewer);

        if (! $source) {
            return $viewer;
        }

        $who = str_replace(' ', '-', $source instanceof AssistantAvatar ? $source->full_name : $source->name);

        return collect($this->list()['viewers'] ?? [])->first(fn (array $entry): bool => strcasecmp($entry['who'] ?? '', $who) === 0)['id'] ?? null;
    }

    /** @return array<int, array{id: string, name: string}> */
    public function kiosks(): array
    {
        return $this->list()['kiosks'] ?? [];
    }

    /** @return array<int, array{title: string|array<string, string>, buttons: array<int, array<string, mixed>>}> */
    public function commands(): array
    {
        return Cache::remember('assistant-mcp-engine.eyes.commands', 300, fn (): array => $this->get('commands.json')['groups'] ?? []);
    }

    /** Sends a command to the viewer's HUD; returns the error, or null once sent. */
    public function say(string $viewer, string $command): ?string
    {
        if ($source = $this->announcedSource($viewer)) {
            return $this->sayAt((array) $source->viewer, $command);
        }

        $base = 'v/'.rawurlencode($viewer).'/';
        $hud = $this->get($base.'last/hud.json')['token'] ?? null;

        if (! is_string($hud)) {
            return __('avatars.viewer.no_hud');
        }

        return $this->post($base.'api/say', ['token' => $hud, 'text' => $command]);
    }

    /** @return array{viewer: ?string, on: bool} */
    public function shown(string $kiosk): array
    {
        $shown = $this->get('kiosk/'.rawurlencode($kiosk).'/shown');

        return ['viewer' => $shown['viewer'] ?? null, 'on' => (bool) ($shown['on'] ?? false)];
    }

    public function show(string $kiosk, string $viewer): ?string
    {
        return $this->post('kiosk/'.rawurlencode($kiosk).'/show', ['viewer' => $viewer]);
    }

    public function power(string $kiosk, bool $on): ?string
    {
        return $this->post('kiosk/'.rawurlencode($kiosk).'/power', ['on' => $on]);
    }

    /**
     * The viewers announced lately (avatars', then shared cameras'), as the eyes host lists its own.
     *
     * @return list<array{id: string, name: string, who: string, self: bool}>
     */
    private function announced(): array
    {
        $since = now()->subSeconds((int) config('assistant-mcp-engine.eyes.announce_ttl'));
        $entry = fn (string $id, ?array $viewer, string $name): array => [
            'id' => $id,
            'name' => $viewer['name'] ?? $name,
            'who' => str_replace(' ', '-', $name),
            'self' => (bool) ($viewer['self'] ?? false),
        ];

        return [
            ...AssistantAvatar::query()->where('enabled', true)->where('viewer_seen_at', '>=', $since)->orderBy('id')->get()
                ->map(fn (AssistantAvatar $avatar): array => $entry(self::ANNOUNCED.$avatar->getKey(), $avatar->viewer, $avatar->full_name))->all(),
            ...AssistantCamera::query()->where('viewer_seen_at', '>=', $since)->orderBy('id')->get()
                ->map(fn (AssistantCamera $camera): array => $entry(self::CAMERA.$camera->getKey(), $camera->viewer, $camera->name))->all(),
        ];
    }

    /** The avatar or shared camera behind an announced viewer id, while its announcement holds. */
    private function announcedSource(string $viewer): AssistantAvatar|AssistantCamera|null
    {
        $source = match (true) {
            (bool) preg_match('/^'.self::ANNOUNCED.'(\d+)$/', $viewer, $match) => AssistantAvatar::query()->where('enabled', true)->find((int) $match[1]),
            (bool) preg_match('/^'.self::CAMERA.'(\d+)$/', $viewer, $match) => AssistantCamera::query()->find((int) $match[1]),
            default => null,
        };

        return $source?->viewer_seen_at?->gte(now()->subSeconds((int) config('assistant-mcp-engine.eyes.announce_ttl'))) ? $source : null;
    }

    /**
     * Sends a command to an announced viewer's HUD door, with the HUD token of its live view.
     *
     * @param  array<string, mixed>  $viewer
     */
    private function sayAt(array $viewer, string $command): ?string
    {
        try {
            $hud = Http::timeout(10)->get('http://'.$viewer['live'].'/last/hud.json')->json('token');

            if (! is_string($hud) || blank($viewer['door'] ?? null)) {
                return __('avatars.viewer.no_hud');
            }

            $response = Http::timeout(10)->acceptJson()->post('http://'.$viewer['door'].'/say', ['token' => $hud, 'text' => $command]);
        } catch (Throwable) {
            return __('avatars.viewer.unreachable');
        }

        return $response->successful() ? null : (string) ($response->json('error') ?? $response->status());
    }

    /** @return array{viewers?: array<int, array<string, string>>, kiosks?: array<int, array<string, string>>} */
    private function list(): array
    {
        if (! $this->enabled()) {
            return [];
        }

        return Cache::remember('assistant-mcp-engine.eyes.viewers', 60, fn (): array => $this->get('viewers.json'));
    }

    /** @return array<string, mixed> */
    private function get(string $path): array
    {
        if (! $this->enabled()) {
            return [];
        }

        try {
            $response = $this->http()->get($path);

            return $response->successful() ? (array) $response->json() : [];
        } catch (Throwable) {
            return [];
        }
    }

    /** @param array<string, mixed> $data */
    private function post(string $path, array $data): ?string
    {
        if (! $this->enabled()) {
            return __('avatars.viewer.unreachable');
        }

        try {
            $response = $this->http()->post($path, $data);
        } catch (Throwable) {
            return __('avatars.viewer.unreachable');
        }

        return $response->successful() ? null : (string) ($response->json('error') ?? $response->status());
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('assistant-mcp-engine.eyes.url'), '/'))
            ->withToken((string) $this->token())
            ->acceptJson()
            ->timeout(10);
    }

    private function token(): ?string
    {
        $file = config('assistant-mcp-engine.eyes.token_file');

        if (! $file || ! is_readable($file)) {
            return null;
        }

        return trim((string) file_get_contents($file)) ?: null;
    }
}
