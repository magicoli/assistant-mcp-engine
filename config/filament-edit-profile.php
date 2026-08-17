<?php

return [
    'name_column' => 'name',
    'locale_column' => 'locale',
    // 'theme_color_column' => 'theme_color',
    'avatar_column' => 'avatar_url',
    // Not FILESYSTEM_DISK: that is 'local' here, whose served route rejects any unsigned URL with
    // a 403, and an avatar is read as a plain URL everywhere Filament shows one. Same reasoning as
    // App\Models\Concerns\HasAvatarMedia, which pins its collection to the public disk.
    'disk' => 'public',
    'visibility' => 'public', // or replace by filesystem disk visibility with fallback value
];
