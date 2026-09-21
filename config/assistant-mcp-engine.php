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
    | Assistant resolution strategy
    |--------------------------------------------------------------------------
    |
    | How Assistant::current() finds the current Assistant:
    |
    | - 'tenant' (default): the Assistant behind the current panel tenant, one per tenant.
    | - 'user': the signed-in user's own Assistant (owner_id), created on first access,
    |   whichever tenant is open.
    |
    */

    'resolve_assistant_by' => 'tenant',

    /*
    |--------------------------------------------------------------------------
    | Tenant model
    |--------------------------------------------------------------------------
    |
    | The host's tenant model, with the 'tenant' strategy, when it is not Assistant itself. Null
    | means the panel's tenant is the Assistant.
    |
    */

    'tenant_model' => null,

    /*
    |--------------------------------------------------------------------------
    | Tenant → Assistant relation
    |--------------------------------------------------------------------------
    |
    | With tenant_model: the relation or accessor on the tenant model that returns its
    | Assistant, 'assistant' for a plain hasOne.
    |
    */

    'tenant_assistant_relation' => null,

    /*
    |--------------------------------------------------------------------------
    | Tenant slug attribute
    |--------------------------------------------------------------------------
    |
    | With tenant_model: the attribute of the tenant record that Assistant::oauthUrl() uses as slug.
    |
    */

    'tenant_slug_attribute' => 'slug',

];
