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

    /*
    |--------------------------------------------------------------------------
    | Admin panel id
    |--------------------------------------------------------------------------
    |
    | The Filament panel id of the consuming app's own admin panel — the engine doesn't own
    | that panel's provider class (same reasoning as general_settings_class above), so it's
    | compared as a plain string (see ToolsWidget::mount()) instead of importing a concrete
    | PanelProvider. Override only if the consumer's admin panel id isn't 'admin'.
    |
    */

    'admin_panel_id' => 'admin',

    /*
    |--------------------------------------------------------------------------
    | Tenant → Assistant relation
    |--------------------------------------------------------------------------
    |
    | Filament widgets that need "the current Assistant" (AssistantWidget, ToolsWidget) read it
    | from Filament::getTenant() via Assistant::resolveFromTenant(). Left null (the default), the
    | panel's tenant model IS Assistant itself - this engine's own tenancy, nothing to resolve.
    |
    | A host whose tenant is a different model with its own Assistant (bokit-light's Property,
    | one optional Assistant per property, say) sets this to the relation/accessor name on ITS
    | tenant model that reaches it - 'assistant' for a plain hasOne, most commonly.
    |
    */

    'tenant_assistant_relation' => null,

];
