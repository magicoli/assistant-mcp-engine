<?php

namespace Magicoli\AssistantMcpEngine\Models\Concerns;

use Filament\Models\Contracts\HasAvatar;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * Media-library-backed avatar handling, for a model with no column of its own to hold one (Assistant;
 * User has a real avatar_url column, see HasFilamentAvatar). The model must also declare
 * `implements HasMedia, HasAvatar`, which a trait cannot add.
 *
 * @see HasAvatar Filament reads getFilamentAvatarUrl() for the user menu and avatar components.
 */
trait HasAvatarMedia
{
    use InteractsWithMedia;

    public const AVATAR_COLLECTION = 'avatar';

    /**
     * Pinned to the `public` disk: the default (`local`, storage/app/private) is served through a route
     * that rejects unsigned URLs, and getFilamentAvatarUrl() returns a plain URL.
     */
    public function registerMediaCollections(): void
    {
        $this
            ->addMediaCollection(self::AVATAR_COLLECTION)
            ->useDisk('public')
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp', 'image/gif'])
            ->singleFile();
    }

    public function getFilamentAvatarUrl(): ?string
    {
        return $this->getFirstMediaUrl(self::AVATAR_COLLECTION) ?: null;
    }
}
