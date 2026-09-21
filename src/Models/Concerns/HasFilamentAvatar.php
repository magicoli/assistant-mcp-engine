<?php

namespace Magicoli\AssistantMcpEngine\Models\Concerns;

use Illuminate\Support\Facades\Storage;

trait HasFilamentAvatar
{
    /**
     * The avatar saved by the profile form (the plugin's field, a path in `avatar_url`), else Gravatar,
     * which falls back to its robohash generator so nobody gets an empty circle.
     */
    public function getFilamentAvatarUrl(): ?string
    {
        if (filled($this->avatar_url)) {
            return Storage::disk(config('filament-edit-profile.disk', 'public'))->url($this->avatar_url);
        }

        return 'https://www.gravatar.com/avatar/'.md5(strtolower(trim($this->email))).'?d=robohash&s=200';
    }
}
