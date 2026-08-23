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
    | How Assistant::current() (read by AssistantWidget, ToolsWidget, EditAssistantProfile - the
    | one entry point every "what's the current Assistant" call site shares) finds it:
    |
    | - 'tenant' (the default): via resolveFromTenant(Filament::getTenant()) - a panel tenanted
    |   by Assistant itself, or by a host model with its own tenant_assistant_relation to one.
    |   Right for a host where each tenant genuinely has its own separate Assistant.
    | - 'user': via forUser($user) instead, entirely independent of whatever tenant/panel is
    |   currently active - one Assistant per user (owner_id), created on first access. Right for
    |   a host whose users each manage several of its own tenants (bokit-light's properties) and
    |   want one Assistant/MCP connection covering all of them, not one per tenant.
    |
    */

    'resolve_assistant_by' => 'tenant',

    /*
    |--------------------------------------------------------------------------
    | Tenant model
    |--------------------------------------------------------------------------
    |
    | Only meaningful with resolve_assistant_by = 'tenant' above. The consuming app's own tenant
    | model, if it isn't Assistant itself - a static setting, not something resolved live:
    | migrations and console commands run with no Filament tenant in scope at all, and every
    | place that needs "the current tenant" reads this same config rather than each guessing its
    | own way to the same answer.
    |
    | Left null (the default), the panel's tenant model IS Assistant - this engine's own
    | tenancy, nothing to resolve. A host whose tenant is a different model with its own
    | Assistant (one per tenant, unlike the 'user' strategy above) sets this to that model's
    | class.
    |
    */

    'tenant_model' => null,

    /*
    |--------------------------------------------------------------------------
    | Tenant → Assistant relation
    |--------------------------------------------------------------------------
    |
    | Only meaningful alongside tenant_model above. The relation/accessor name on the host's own
    | tenant model that reaches its Assistant - 'assistant' for a plain hasOne, most commonly.
    | Assistant::resolveFromTenant() (read by AssistantWidget/ToolsWidget) and Assistant::
    | tenant() (the inverse direction, read by oauthUrl() for a URL that matches the tenant's own
    | slug rather than the Assistant's separately-generated one) both use it.
    |
    */

    'tenant_assistant_relation' => null,

    /*
    |--------------------------------------------------------------------------
    | Tenant slug attribute
    |--------------------------------------------------------------------------
    |
    | Only meaningful alongside tenant_model above. The attribute Assistant::oauthUrl() reads the
    | slug from on the host's own tenant record, so the MCP URL matches the same slug the tenant
    | is reachable at everywhere else in the host app (Filament's own ->tenant(..., slugAttribute:
    | ...) is usually the same value) rather than the Assistant's own separately-generated one.
    |
    */

    'tenant_slug_attribute' => 'slug',

];
