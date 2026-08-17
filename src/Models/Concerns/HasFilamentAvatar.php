<?php

namespace Magicoli\AssistantMcpEngine\Models\Concerns;

use Illuminate\Support\Facades\Storage;

trait HasFilamentAvatar
{
    /**
     * The avatar saved by the profile form reached from the user menu — the plugin's own field,
     * a path in `avatar_url`. Failing that, Gravatar, which itself falls back to its built-in
     * robot generator (`d=robohash`) when the address has no photo, so nobody is left with an
     * empty circle.
     */
    public function getFilamentAvatarUrl(): ?string
    {
        if (filled($this->avatar_url)) {
            return Storage::disk(config('filament-edit-profile.disk', 'public'))->url($this->avatar_url);
        }

        return 'https://www.gravatar.com/avatar/'.md5(strtolower(trim($this->email))).'?d=robohash&s=200';
    }
}
