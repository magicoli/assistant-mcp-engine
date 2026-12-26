<?php

use Magicoli\AssistantMcpEngine\Models\AssistantAiModelOption;
use Magicoli\AssistantMcpEngine\Support\Ai\ModelUse;
use Magicoli\AssistantMcpEngine\Support\Ai\ResolveAiModel;
use Magicoli\AssistantMcpEngine\Tests\Fixtures\GeneralSettings;

/** The app's Settings, as the spatie settings class of the host app holds them. */
function appSettings(array $ai): void
{
    $settings = new GeneralSettings;
    $settings->ai = $ai;
    app()->instance(GeneralSettings::class, $settings);
    config(['assistant-mcp-engine.general_settings_class' => GeneralSettings::class]);
}

describe('without a row', function () {
    test('the user\'s own choice comes first, and a turn gets what the page shows', function () {
        [$owner, $assistant] = assistantWithOwner();
        appSettings(['default' => 'openrouter', 'models' => ['openrouter' => 'openrouter/free']]);
        $owner->update(['options' => ['ai' => ['default' => 'mistral', 'models' => ['mistral' => 'mistral-medium-latest']]]]);

        expect(ResolveAiModel::withoutRow(ModelUse::Conversation, $owner))->toBe(['mistral', 'mistral-medium-latest'])
            ->and(ResolveAiModel::default($owner, $assistant))->toBe(['mistral', 'mistral-medium-latest']);
    });

    test('with only the app\'s Settings, the app\'s model; its designated row wins over them', function () {
        [$owner, $assistant] = assistantWithOwner();
        appSettings(['default' => 'openrouter', 'model' => 'openrouter/free']);

        expect(ResolveAiModel::withoutRow(ModelUse::Conversation, $owner))->toBe(['openrouter', 'openrouter/free'])
            ->and(ResolveAiModel::default($owner, $assistant))->toBe(['openrouter', 'openrouter/free'])
            ->and(ResolveAiModel::withoutRow(ModelUse::Failover, $owner))->toBe([null, null]);

        AssistantAiModelOption::create(['provider' => 'anthropic', 'model' => 'claude-sonnet-5-5'])->markAsDefault();
        AssistantAiModelOption::create(['provider' => 'openrouter', 'model' => 'anthropic/claude-sonnet-5.5'])->markAsFailover();

        expect(ResolveAiModel::withoutRow(ModelUse::Conversation, $owner))->toBe(['anthropic', 'claude-sonnet-5-5'])
            ->and(ResolveAiModel::withoutRow(ModelUse::Failover, $owner))->toBe(['openrouter', 'anthropic/claude-sonnet-5.5']);
    });

    test('with nothing set anywhere, no model and no fallback; a turn still gets the configured provider', function () {
        [$owner, $assistant] = assistantWithOwner();
        appSettings([]);
        config(['ai.default' => 'openai']);

        expect(ResolveAiModel::withoutRow(ModelUse::Conversation, $owner))->toBe([null, null])
            ->and(ResolveAiModel::withoutRow(ModelUse::Failover, $owner))->toBe([null, null])
            ->and(ResolveAiModel::default($owner, $assistant))->toBe(['openai', null]);
    });
});
