<?php

use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;

if (! function_exists('settings')) {
    /**
     * Reads a preference through the full cascade: the current Assistant's override, else the current
     * user's (their cross-assistant default), else the app-wide admin setting, else config(). Same
     * signature and key space as config(): a value present at any level REPLACES the level below, and
     * config is only the seed nobody has overridden.
     *
     * The app-wide settings class is config('assistant-mcp-engine.general_settings_class'), defaulting to
     * App\Settings\GeneralSettings (the spatie/laravel-settings convention), since the engine does not own
     * the app's settings class.
     *
     * $user and $assistant name the context explicitly, for code running outside a request (a queued
     * chat turn has neither a signed-in user nor a tenant); left null, they are the signed-in user and
     * the panel's tenant.
     */
    function settings(string $key, mixed $default = null, ?Model $user = null, ?Model $assistant = null): mixed
    {
        $settingsClass = config('assistant-mcp-engine.general_settings_class', 'App\\Settings\\GeneralSettings');

        $base = data_get(app($settingsClass), $key);
        $base = blank($base) ? config($key, $default) : $base;

        if (($user ??= auth()->user()) && method_exists($user, 'option')) {
            $base = $user->option($key, $base);
        }

        try {
            $assistant ??= Filament::getTenant();
        } catch (Throwable) {
            // No panel/tenant context (console, queue, tests without one).
        }

        if ($assistant && method_exists($assistant, 'option')) {
            $base = $assistant->option($key, $base);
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
