<?php

use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Support\AiProviderOptions;

describe("an assistant's own provider keys", function () {
    test('are set from the command, never printed, and forgotten on demand', function () {
        $assistant = Assistant::factory()->create(['slug' => 'nelly']);

        $this->artisan('assistant:provider-key', ['assistant' => 'nelly', 'provider' => 'hetzner'])
            ->expectsQuestion('Key', 'own-key-1234')
            ->doesntExpectOutputToContain('own-key-1234')
            ->assertSuccessful();

        expect($assistant->fresh()->providerKey('hetzner'))->toBe('own-key-1234');

        $this->artisan('assistant:provider-key', ['assistant' => 'nelly', 'provider' => 'hetzner', '--forget' => true])->assertSuccessful();

        expect($assistant->fresh()->providerKey('hetzner'))->toBeNull();
    });

    test('are refused for an unknown provider or an empty key', function () {
        Assistant::factory()->create(['slug' => 'nelly']);

        $this->artisan('assistant:provider-key', ['assistant' => 'nelly', 'provider' => 'nope'])->assertFailed();
        $this->artisan('assistant:provider-key', ['assistant' => 'nelly', 'provider' => 'hetzner'])
            ->expectsQuestion('Key', '')
            ->assertFailed();
    });

    test('make their provider available without a server key', function () {
        config(['ai.providers.hetzner.key' => null]);
        expect(AiProviderOptions::options())->not->toHaveKey('hetzner');

        Assistant::factory()->create(['provider_keys' => ['hetzner' => 'own-key']]);

        expect(AiProviderOptions::options())->toHaveKey('hetzner', 'Hetzner');
    });

});
