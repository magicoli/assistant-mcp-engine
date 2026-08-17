<?php

namespace Magicoli\AssistantMcpEngine\Models\Concerns;

use Filament\Models\Contracts\HasAvatar;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * Media-library-backed avatar handling, for a model with no column of its own to hold one.
 * Currently Assistant only — User has a real avatar_url column instead, populated by the
 * profile form's own shouldShowAvatarForm(), so it reads that column directly (see
 * HasFilamentAvatar) rather than using this trait.
 *
 * The model must also declare `implements HasMedia, HasAvatar` (PHP has no way to add
 * interfaces from a trait).
 *
 * @see HasAvatar Filament reads getFilamentAvatarUrl() for the user menu and avatar components.
 */
trait HasAvatarMedia
{
    use InteractsWithMedia;

    public const AVATAR_COLLECTION = 'avatar';

    /**
     * Deliberately pinned to the `public` disk. Without it the collection inherits
     * config('filament.default_filesystem_disk') — `local`, i.e. storage/app/private, whose
     * served route rejects any unsigned URL with a 403. getFilamentAvatarUrl() returns a plain
     * URL, so every avatar outside a form (user menu, tenant menu, tables) rendered as its alt
     * text. An avatar is a public-facing asset; it belongs on the public disk.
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
