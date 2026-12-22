<?php

namespace Magicoli\AssistantMcpEngine\Support;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;
use Throwable;

/**
 * The viewers that show what an avatar sees, served by their host behind one token (config
 * assistant-mcp-engine.eyes): which avatars have one, the shared HUD command list, the commands
 * themselves and the kiosk screens.
 */
class ViewerEyes
{
    public function enabled(): bool
    {
        return $this->token() !== null;
    }

    /**
     * The viewer of this avatar, matched by its in-world name.
     *
     * @return array{id: string, name: string, who: string}|null
     */
    public function viewerFor(AssistantAvatar $avatar): ?array
    {
        $who = str_replace(' ', '-', $avatar->full_name);

        return collect($this->list()['viewers'] ?? [])->first(fn (array $viewer): bool => strcasecmp($viewer['who'] ?? '', $who) === 0);
    }

    /**
     * The viewers this user may see and drive: every one for an app administrator, otherwise those of
     * the avatars of the assistants they administer.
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
            $viewers = array_filter($viewers, fn (array $viewer): bool => in_array($viewer['id'] ?? null, $ids, true));
        }

        return array_values($viewers);
    }

    /** @return array<int, array{id: string, name: string, who: string}> */
    public function viewers(): array
    {
        return $this->list()['viewers'] ?? [];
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
