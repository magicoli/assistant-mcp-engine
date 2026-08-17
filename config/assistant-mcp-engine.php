<?php

return [

    /*
    |--------------------------------------------------------------------------
    | General settings class
    |--------------------------------------------------------------------------
    |
    | The consuming app's own spatie/laravel-settings class (see settings()' own docblock,
    | app/Support/settings.php) — the engine doesn't own it, same reasoning as AssistantUser not
    | owning the app's own User model. Override only if the consumer doesn't keep it at the
    | conventional App\Settings\GeneralSettings path.
    |
    */

    'general_settings_class' => 'App\\Settings\\GeneralSettings',

];
