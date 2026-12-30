<?php

namespace Magicoli\AssistantMcpEngine\Tests;

use AndreiIonita\BladeRemixIcon\BladeRemixIconServiceProvider;
use BladeUI\Heroicons\BladeHeroiconsServiceProvider;
use BladeUI\Icons\BladeIconsServiceProvider;
use DirectoryTree\ImapEngine\Laravel\ImapServiceProvider;
use Filament\Actions\ActionsServiceProvider;
use Filament\FilamentServiceProvider;
use Filament\Forms\FormsServiceProvider;
use Filament\Infolists\InfolistsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\Schemas\SchemasServiceProvider;
use Filament\Support\SupportServiceProvider;
use Filament\Tables\TablesServiceProvider;
use Filament\Widgets\WidgetsServiceProvider;
use Laravel\Ai\AiServiceProvider;
use Laravel\Mcp\Server\McpServiceProvider;
use Laravel\Passport\PassportServiceProvider;
use Laravel\Sanctum\SanctumServiceProvider;
use Livewire\LivewireServiceProvider;
use Magicoli\AssistantMcpEngine\AssistantMcpEngineServiceProvider;
use RyanChandler\BladeCaptureDirective\BladeCaptureDirectiveServiceProvider;
use Spatie\LaravelSettings\LaravelSettingsServiceProvider;
use Spatie\MediaLibrary\MediaLibraryServiceProvider;
use Spatie\Permission\PermissionServiceProvider;
use Magicoli\AssistantMcpEngine\Tests\Fixtures\AppPanelProvider;
use Magicoli\AssistantMcpEngine\Tests\Fixtures\GeneralSettings;
use Magicoli\AssistantMcpEngine\Tests\Fixtures\User;
use Orchestra\Testbench\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** The providers a host app gets from package discovery, in the order the engine needs them. */
    protected function getPackageProviders($app)
    {
        return [
            LivewireServiceProvider::class,
            BladeIconsServiceProvider::class,
            BladeHeroiconsServiceProvider::class,
            BladeRemixIconServiceProvider::class,
            BladeCaptureDirectiveServiceProvider::class,
            SupportServiceProvider::class,
            ActionsServiceProvider::class,
            FormsServiceProvider::class,
            InfolistsServiceProvider::class,
            NotificationsServiceProvider::class,
            SchemasServiceProvider::class,
            TablesServiceProvider::class,
            WidgetsServiceProvider::class,
            FilamentServiceProvider::class,
            PermissionServiceProvider::class,
            MediaLibraryServiceProvider::class,
            LaravelSettingsServiceProvider::class,
            SanctumServiceProvider::class,
            PassportServiceProvider::class,
            ImapServiceProvider::class,
            AiServiceProvider::class,
            McpServiceProvider::class,
            AssistantMcpEngineServiceProvider::class,
            AppPanelProvider::class,
        ];
    }

    protected function defineEnvironment($app)
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
        $app['config']->set('database.default', 'testing');
        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('assistant-mcp-engine.general_settings_class', GeneralSettings::class);
        // The test process itself holds far more than a worker: only the test of that limit sets it.
        $app['config']->set('assistant-mcp-engine.in_world.queued.memory_mb', 1_000_000);
        $app['config']->set('assistant-mcp-engine.tasks.memory_mb', 1_000_000);
    }
}
