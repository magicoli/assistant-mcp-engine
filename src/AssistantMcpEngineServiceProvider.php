<?php

namespace Magicoli\AssistantMcpEngine;

use Livewire\Livewire;
use Magicoli\AssistantMcpEngine\Livewire\AiPreferenceForm;
use Magicoli\AssistantMcpEngine\Livewire\ConnectedApps;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class AssistantMcpEngineServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('assistant-mcp-engine')
            ->hasConfigFile(['ai', 'mcp', 'passport', 'prompts', 'permission', 'settings', 'filament-edit-profile', 'assistant-mcp-engine'])
            // Not ->hasViews(): same namespacing issue as translations (see packageBooted()) —
            // it always registers the package's views under an "assistant-mcp-engine::" prefix,
            // but every moved Filament page/widget/Livewire component references its own view
            // by a bare path (e.g. protected string $view = 'filament.app.pages.chat';, copied
            // unchanged from the app). Handled manually in packageBooted() instead.
            // Run straight from the package, no publish-then-copy step — same reasoning as
            // magicoli/two-way-ticket's own provider (timestamp prefixes already order these
            // correctly regardless of which path they load from).
            ->runsMigrations()
            ->hasMigrations([
                '0001_01_01_000000_create_users_table',
                '2022_12_14_083707_create_settings_table',
                '2026_07_30_232252_create_assistants_table',
                '2026_07_30_235240_add_custom_fields_to_users_table',
                '2026_07_30_235241_add_avatar_url_to_users_table',
                '2026_07_30_235242_add_locale_to_users_table',
                '2026_07_30_235243_add_theme_color_to_users_table',
                '2026_07_31_032556_create_permission_tables',
                '2026_07_31_034810_add_is_admin_to_users_table',
                '2026_07_31_064747_add_name_and_slug_to_assistants_table',
                '2026_07_31_071816_create_personal_access_tokens_table',
                '2026_07_31_152858_create_media_table',
                '2026_07_31_153000_drop_avatar_url_from_users_table',
                '2026_07_31_154103_add_owner_id_to_assistants_table',
                '2026_08_03_215216_add_avatar_url_to_users_table',
                '2026_08_04_124442_create_agent_conversations_table',
                '2026_08_04_141828_add_options_to_assistants_table',
                '2026_08_04_142040_add_options_to_users_table',
                '2026_08_05_012203_create_oauth_auth_codes_table',
                '2026_08_05_012204_create_oauth_access_tokens_table',
                '2026_08_05_012205_create_oauth_refresh_tokens_table',
                '2026_08_05_012206_create_oauth_clients_table',
                '2026_08_05_012207_create_oauth_device_codes_table',
                '2026_08_09_220009_create_mail_accounts_table',
                '2026_08_10_130120_create_skills_table',
                '2026_08_11_001048_create_memories_table',
                '2026_08_15_090001_create_ai_model_options_table',
                '2026_08_23_120000_rename_skills_to_assistant_skills_table',
                '2026_08_23_120001_rename_memories_to_assistant_memories_table',
                '2026_08_23_120002_rename_mail_accounts_to_assistant_mail_accounts_table',
                '2026_08_23_120003_rename_ai_model_options_to_assistant_ai_model_options_table',
            ])
            ->hasRoute('ai')
            ->hasRoute('channels');
    }

    /**
     * Not $package->hasTranslations(): spatie/laravel-package-tools always namespaces
     * translations under the package's own short name (loadTranslationsFrom($path,
     * 'assistant-mcp-engine')), which would force every __('common.xxx')/__('assistants.xxx')
     * call site across both this package's own code and any consumer to become
     * __('assistant-mcp-engine::common.xxx') instead. Calling loadTranslationsFrom() directly
     * here, with no namespace argument, registers an *unnamespaced* path instead
     * (Translator::addPath(), confirmed by reading vendor/laravel/framework's own source) —
     * this package's lang/en/common.php merges into the app's own 'common' translation group,
     * so every existing call site keeps working completely unchanged, and a consumer can still
     * override any string by shipping its own lang/en/common.php with the same keys.
     */
    public function packageBooted(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../lang');

        // addLocation(), not loadViewsFrom(): the latter only ever registers a namespaced
        // path (Illuminate\Support\ServiceProvider::loadViewsFrom() calls addNamespace(),
        // unconditionally — confirmed by reading vendor/laravel/framework's own source, same
        // as loadTranslationsFrom() without the unnamespaced-when-no-namespace-given escape
        // hatch translations have). addLocation() appends a plain search path to the view
        // finder instead — view('filament.app.pages.chat') resolves here whenever the
        // consuming app has no file of its own at that path, exactly like the translation
        // merge above; a consumer can still override any view by shipping its own copy at the
        // same bare path, since addLocation() is appended after the app's own resources/views.
        $this->callAfterResolving('view', function ($view): void {
            $view->addLocation(__DIR__.'/../resources/views');
        });

        // Livewire's own directory-based auto-discovery only scans config('livewire.class_
        // namespace') (App\Livewire by default) — these two classes live outside it, so
        // they're never auto-registered under any name at all. Left unregistered, a raw
        // Livewire::test(AiPreferenceForm::class) resolves the class through Finder's own
        // FQCN-based fallback naming (the fully namespaced, kebab-cased path), while
        // BaseProfileForm's own getName() override (both classes extend it, for the plugin's
        // customProfileComponents() slot) returns a completely different name (snake_case of
        // just the class basename) — that mismatch between the name Livewire mounted the
        // component under and the name embedded in its own rendered snapshot is exactly what
        // corrupted every subsequent request against it (confirmed live: an empty snapshot
        // array on the very first fillForm()/set() call, "Invalid Livewire snapshot
        // structure"). Registering explicitly under getName()'s own name is what the app's
        // own filesystem auto-discovery happened to approximate before the move (though not
        // exactly — the real fix is pinning both to agree, not reproducing the coincidence).
        Livewire::component('ai_preference_form', AiPreferenceForm::class);
        Livewire::component('connected_apps', ConnectedApps::class);
    }
}
