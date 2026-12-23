<?php

use Magicoli\AssistantMcpEngine\Models\Assistant;

/** The migration that moves an assistant's models into its Models table. */
function modelRowsMigration(): object
{
    return require __DIR__.'/../../database/migrations/2026_12_23_120000_move_assistant_models_to_rows.php';
}

describe('moving models to rows', function () {
    test('a default and a failover become rows for every channel, the dead admin keys go', function () {
        $assistant = Assistant::factory()->create(['options' => [
            'ai' => ['default_option_id' => 3, 'failover_option_id' => 5, 'default' => 'anthropic', 'model' => 'm', 'models' => ['anthropic' => 'm'], 'notes' => 'n'],
            'talk' => ['actor' => 'users/olivier'],
        ]]);
        $untouched = Assistant::factory()->create(['options' => ['timezone' => 'UTC']]);

        modelRowsMigration()->up();

        expect($assistant->fresh()->options)->toBe([
            'ai' => ['notes' => 'n', 'models' => [modelRow('conversation', 3), modelRow('failover', 5)]],
            'talk' => ['actor' => 'users/olivier'],
        ])->and($untouched->fresh()->options)->toBe(['timezone' => 'UTC']);
    });

    test('going back puts the every-channel rows back', function () {
        $assistant = Assistant::factory()->create(['options' => ['ai' => ['models' => [
            modelRow('conversation', 3), modelRow('conversation', 4, 'talk'), modelRow('failover', 5),
        ]]]]);

        modelRowsMigration()->down();

        expect($assistant->fresh()->options)->toBe(['ai' => ['default_option_id' => 3, 'failover_option_id' => 5]]);
    });
});
