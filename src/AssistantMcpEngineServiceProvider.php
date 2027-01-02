<?php

namespace Magicoli\AssistantMcpEngine;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Contracts\ConversationStore;
use Laravel\Ai\Events\AgentFailedOver;
use Laravel\Ai\Events\AgentPrompted;
use Laravel\Ai\Events\AgentStreamed;
use Laravel\Ai\Events\ProviderFailedOver;
use Laravel\Ai\Events\StepCompleted;
use Laravel\Ai\Events\ToolInvoked;
use League\Flysystem\Filesystem;
use League\Flysystem\WebDAV\WebDAVAdapter;
use Livewire\Livewire;
use Magicoli\AssistantMcpEngine\Ai\InWorld\TurnBeat;
use Magicoli\AssistantMcpEngine\Console\AssistantNextcloudCommand;
use Magicoli\AssistantMcpEngine\Console\AssistantProviderKeyCommand;
use Magicoli\AssistantMcpEngine\Console\AssistantTalkCommand;
use Magicoli\AssistantMcpEngine\Console\AvatarTokenCommand;
use Magicoli\AssistantMcpEngine\Console\CameraCommand;
use Magicoli\AssistantMcpEngine\Console\ConversationSummaryCommand;
use Magicoli\AssistantMcpEngine\Console\GridCommand;
use Magicoli\AssistantMcpEngine\Console\InWorldRecoverCommand;
use Magicoli\AssistantMcpEngine\Console\RunningTurnsCommand;
use Magicoli\AssistantMcpEngine\Console\RolesCommand;
use Magicoli\AssistantMcpEngine\Livewire\AiPreferenceForm;
use Magicoli\AssistantMcpEngine\Livewire\ApiTokens;
use Magicoli\AssistantMcpEngine\Livewire\ConnectedApps;
use Magicoli\AssistantMcpEngine\Support\Ai\AssistantImages;
use Magicoli\AssistantMcpEngine\Support\Ai\MemoryClaims;
use Magicoli\AssistantMcpEngine\Support\Ai\ProviderFailures;
use Magicoli\AssistantMcpEngine\Support\Ai\RecordingConversationStore;
use Sabre\DAV\Client;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class AssistantMcpEngineServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('assistant-mcp-engine')
            ->hasConfigFile(['ai', 'mcp', 'passport', 'prompts', 'permission', 'settings', 'filament-edit-profile', 'assistant-mcp-engine'])
            // Not ->hasViews(): it registers the views under an "assistant-mcp-engine::" prefix, while the pages
            // and components reference their views by bare path (packageBooted() registers them instead).
            //
            // Migrations run straight from the package, with no publish-then-copy step: their timestamp prefixes
            // order them whichever path they load from.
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
                '2026_11_11_174443_move_agent_conversation_messages_to_steps',
                '2026_12_06_120000_create_assistant_avatars_table',
                '2026_12_08_120000_create_assistant_avatar_conversations_table',
                '2026_12_15_100000_point_stored_class_names_to_the_engine',
                '2026_12_15_100001_create_assistant_memory_revisions_table',
                '2026_12_15_100002_create_assistant_assistant_skill_table',
                '2026_12_15_100003_create_assistant_chats_table',
                '2026_12_15_100004_give_every_memory_an_assistant',
                '2026_12_15_100005_create_assistant_assistant_mail_account_table',
                '2026_12_15_180000_add_nextcloud_to_assistants_table',
                '2026_12_15_181558_add_assistant_id_to_mcp_tokens',
                '2026_12_15_222801_add_talk_bot_to_assistants',
                '2026_12_16_212857_add_always_bcc_to_mail_accounts_table',
                '2026_12_18_120000_list_skills_on_assistants',
                '2026_12_21_120000_add_web_fetch_domains_to_assistant_avatar_conversations',
                '2026_12_21_220000_create_assistant_mcp_servers_table',
                '2026_12_22_120000_add_main_thread_to_assistant_chats',
                '2026_12_22_130000_drop_group_tag_from_assistant_avatars_table',
                '2026_12_22_140000_drop_tool_lists_from_assistant_avatars_table',
                '2026_12_22_150000_add_nextcloud_account_to_assistant_mcp_servers_table',
                '2026_12_22_160000_add_provider_keys_to_assistants_table',
                '2026_12_23_100000_add_token_type_to_assistant_mcp_servers_table',
                '2026_12_23_120000_move_assistant_models_to_rows',
                '2026_12_24_100000_add_viewer_to_assistant_avatars_table',
                '2026_12_24_120000_create_assistant_cameras_table',
                '2026_12_25_120000_create_assistant_roles',
                '2026_12_26_100000_create_assistant_tasks_table',
                '2026_12_26_110000_add_for_visitors_to_mcp_tools_table',
                '2026_12_26_120000_make_password_and_connector_optional_on_assistant_avatars',
                '2026_12_26_130000_add_in_flight_to_assistant_avatar_conversations',
                '2026_12_26_140000_add_kind_and_model_to_assistant_tasks',
                '2026_12_29_100000_create_assistant_in_world_turns_table',
                '2026_12_30_100000_add_web_fetch_domains_to_assistant_chats',
                '2027_01_01_100000_add_person_id_to_assistant_memories',
                '2027_01_02_100000_add_timeout_to_assistant_mcp_servers_table',
                '2027_01_02_110000_create_assistant_ignored_people_table',
                '2027_01_02_120000_create_assistant_grids_table',
            ])
            ->hasRoute('ai')
            ->hasRoute('api')
            ->hasRoute('channels')
            ->hasRoute('web')
            ->hasCommands([AvatarTokenCommand::class, CameraCommand::class, AssistantNextcloudCommand::class, AssistantTalkCommand::class, AssistantProviderKeyCommand::class, RolesCommand::class, ConversationSummaryCommand::class, RunningTurnsCommand::class, InWorldRecoverCommand::class, GridCommand::class]);
    }

    /**
     * Not $package->hasTranslations(): it namespaces translations under the package name, so every
     * __('common.xxx') call would become __('assistant-mcp-engine::common.xxx'). loadTranslationsFrom()
     * without a namespace registers an unnamespaced path: lang/en/common.php merges into the app's
     * 'common' group, and a consumer can override any string with its own file.
     */
    public function packageBooted(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../lang');

        // laravel/ai's config sets 'ai.providers' first, so the package's own providers and options
        // join it here: what the app or laravel/ai already sets wins.
        if (! $this->app->configurationIsCached()) {
            config(['ai.providers' => array_replace_recursive(
                (require __DIR__.'/../config/ai.php')['providers'],
                config('ai.providers', []),
            )]);
        }

        $this->app->scoped(AssistantImages::class);

        Event::listen([AgentPrompted::class, AgentStreamed::class], [MemoryClaims::class, 'handle']);
        Event::listen([StepCompleted::class, ToolInvoked::class], fn (StepCompleted|ToolInvoked $event) => TurnBeat::listen($event));
        // laravel/ai keeps each step's raw HTTP response, whose transfer stats hold the request sent: the whole
        // conversation, images included. Over a long turn that adds up; nothing reads them afterwards.
        Event::listen(StepCompleted::class, function (StepCompleted $event): void {
            if ($event->response->raw !== null) {
                $event->response->raw->transferStats = null;
            }
        });

        $this->app->scoped(ProviderFailures::class);
        // laravel/ai's agents fire the subclass, which listeners of the parent do not hear.
        Event::listen([ProviderFailedOver::class, AgentFailedOver::class], [ProviderFailures::class, 'handle']);

        // After laravel/ai's own binding: the history the model gets keeps a record of the tools used.
        $this->app->singleton(ConversationStore::class, fn (): RecordingConversationStore => new RecordingConversationStore(
            config('ai.conversations.connection'),
        ));

        // addLocation() rather than loadViewsFrom(), which only registers a namespaced path:
        // view('filament.app.pages.chat') resolves here when the consumer has no file at that path, and a
        // consumer can override any view by shipping its own copy.
        $this->callAfterResolving('view', function ($view): void {
            $view->addLocation(__DIR__.'/../resources/views');
        });

        // Livewire only auto-discovers classes under config('livewire.class_namespace'), so these two are
        // registered explicitly, under the name BaseProfileForm::getName() returns. A mismatch between that
        // name and the one Livewire mounts the component under corrupts every later request ("Invalid
        // Livewire snapshot structure").
        Livewire::component('ai_preference_form', AiPreferenceForm::class);
        Livewire::component('api_tokens', ApiTokens::class);
        Livewire::component('connected_apps', ConnectedApps::class);

        // Laravel has no WebDAV driver of its own: Flysystem's official adapter, registered the way
        // Laravel documents it.
        Storage::extend('webdav', function ($app, array $config): FilesystemAdapter {
            $adapter = new WebDAVAdapter(new Client($config), $config['prefix'] ?? '');

            return new FilesystemAdapter(new Filesystem($adapter, $config), $adapter, $config);
        });
    }
}
