<?php

use Filament\Facades\Filament;

if (! function_exists('settings')) {
    /**
     * Read a preference through the full cascade: the current Assistant's own override, else
     * the current user's (their own cross-assistant default — useful since one person can own
     * several assistants and probably wants the same provider everywhere, but not necessarily),
     * else the app-wide admin setting, else config(). Same signature and key space as config():
     * a present value at any level REPLACES the level below it; config is only the seed nobody
     * has overridden yet.
     *
     * The app-wide settings class is resolved via config('assistant-mcp-engine.general_settings_class')
     * rather than a hardcoded App\Settings\GeneralSettings reference — the engine doesn't own the
     * consuming app's settings class (same reasoning as AssistantUser not owning User). Defaults
     * to App\Settings\GeneralSettings, the spatie/laravel-settings convention every consumer of
     * this package is expected to have, so this is a zero-config default in practice.
     */
    function settings(string $key, mixed $default = null): mixed
    {
        $settingsClass = config('assistant-mcp-engine.general_settings_class', 'App\\Settings\\GeneralSettings');

        $base = data_get(app($settingsClass), $key);
        $base = blank($base) ? config($key, $default) : $base;

        if (($user = auth()->user()) && method_exists($user, 'option')) {
            $base = $user->option($key, $base);
        }

        try {
            if (($tenant = Filament::getTenant()) && method_exists($tenant, 'option')) {
                $base = $tenant->option($key, $base);
            }
        } catch (Throwable) {
            // No panel/tenant context (console, queue, tests without one).
        }

        return $base;
    }
}

if (! function_exists('cascade_merge')) {
    /**
     * Merge a cascade override onto a base value (the rule used at each cascade step):
     *  - a blank override (null/''/[]) inherits the base;
     *  - two associative arrays (maps) deep-merge recursively, so a lower level can override
     *    one field without losing the rest;
     *  - sequential lists and scalars replace the base.
     */
    function cascade_merge(mixed $base, mixed $override): mixed
    {
        if (blank($override)) {
            return $base;
        }

        if (is_array($base) && is_array($override) && ! array_is_list($base) && ! array_is_list($override)) {
            foreach ($override as $key => $value) {
                $base[$key] = array_key_exists($key, $base) ? cascade_merge($base[$key], $value) : $value;
            }

            return $base;
        }

        return $override;
    }
}
