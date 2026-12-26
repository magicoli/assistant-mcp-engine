<?php

use Illuminate\Support\Sleep;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;

test('counts the running in-world turns and waits for them, not for turns cut long ago', function () {
    Sleep::fake();
    $avatar = AssistantAvatar::factory()->create();
    $this->artisan('assistant:running-turns')->expectsOutputToContain('in-world turns running: 0')->assertSuccessful();

    $running = $avatar->conversations()->create(['key' => 'local', 'in_flight' => ['prompt' => 'Hi', 'tools' => []]]);
    $old = $avatar->conversations()->create(['key' => 'im-1', 'in_flight' => ['prompt' => 'Old', 'tools' => []]]);
    $old->forceFill(['updated_at' => now()->subHour()])->saveQuietly();

    $this->artisan('assistant:running-turns', ['--wait' => 0])->expectsOutputToContain('in-world turns running: 1')->assertFailed();

    $running->update(['in_flight' => null]);
    $this->artisan('assistant:running-turns', ['--wait' => 60])->expectsOutputToContain('in-world turns running: 0')->assertSuccessful();
});
