<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantCamera;
use Magicoli\AssistantMcpEngine\Support\ViewerEyes;
use Magicoli\AssistantMcpEngine\Tests\Fixtures\User;

/** A shared camera of $owner used by $assistant, created by the command, announced with the token it printed. */
function announcedCamera(User $owner, Assistant $assistant, array $viewer = []): AssistantCamera
{
    Artisan::call('assistant:camera', ['name' => 'Assistants Camera', '--owner' => $owner->id, '--assistant' => [$assistant->slug]]);
    $token = trim(Artisan::output());
    $camera = AssistantCamera::query()->where('name', 'Assistants Camera')->firstOrFail();

    app('auth')->forgetGuards();
    test()->withToken($token)
        ->putJson("/api/cameras/{$camera->id}/viewer", [...[
            'live' => '127.0.0.1:6180',
            'door' => '127.0.0.1:9281',
            'commands' => [['title' => 'VIEW', 'buttons' => [['id' => 'front', 'label' => ['en' => 'FRONT'], 'command' => 'eyes front']]]],
        ], ...$viewer])
        ->assertNoContent();
    app('auth')->forgetGuards();
    app('auth')->shouldUse('web');
    test()->flushHeaders();

    return $camera->fresh();
}

describe('a shared camera', function () {
    test('announces itself with its own token; another token or an address elsewhere is refused', function () {
        $owner = User::factory()->create();
        $camera = announcedCamera($owner, Assistant::factory()->create(['owner_id' => $owner->id]));

        expect($camera->viewer)->toMatchArray(['live' => '127.0.0.1:6180', 'door' => '127.0.0.1:9281'])
            ->and($camera->viewer_seen_at)->not->toBeNull()
            ->and($camera->assistants)->toHaveCount(1);

        $token = $owner->createToken('camera', [$camera->announceAbility()])->plainTextToken;
        $this->withToken($token)->putJson("/api/cameras/{$camera->id}/viewer", ['live' => '10.0.0.5:6180'])->assertUnprocessable();
        app('auth')->forgetGuards();
        $this->withToken($owner->createToken('profile', ['view'])->plainTextToken)->putJson("/api/cameras/{$camera->id}/viewer", ['live' => '127.0.0.1:6180'])->assertForbidden();
    });

    test('is listed for its owner and the administrators of the assistants that use it, not for others', function () {
        $owner = User::factory()->create();
        $user = User::factory()->create();
        $camera = announcedCamera($owner, Assistant::factory()->create(['owner_id' => $user->id]));
        $eyes = app(ViewerEyes::class);

        expect(collect($eyes->viewersFor($owner))->pluck('name')->all())->toBe(['Assistants Camera'])
            ->and(collect($eyes->viewersFor($user))->pluck('id')->all())->toBe(["camera-{$camera->id}"])
            ->and($eyes->viewersFor(User::factory()->create()))->toBe([])
            ->and($eyes->upstream("camera-{$camera->id}"))->toBe('127.0.0.1:6180')
            ->and($eyes->commandsFor("camera-{$camera->id}")[0]['title'])->toBe('VIEW');

        $camera->forceFill(['viewer_seen_at' => now()->subHour()])->save();

        expect($eyes->viewersFor($owner))->toBe([]);
    });

    test('its live view goes to its own address and its commands to its own door', function () {
        $owner = User::factory()->create();
        $camera = announcedCamera($owner, Assistant::factory()->create(['owner_id' => $owner->id]));
        Http::fake(['http://127.0.0.1:6180/last/hud.json' => Http::response(['token' => 'hud']), 'http://127.0.0.1:9281/say' => Http::response([])]);

        $this->actingAs($owner, 'web')->get(route('assistant-mcp-engine.eyes.auth'), ['X-Forwarded-Uri' => "/eyes/v/camera-{$camera->id}/vnc.html"])
            ->assertNoContent()->assertHeader('X-Eyes-Upstream', '127.0.0.1:6180');

        expect(app(ViewerEyes::class)->say("camera-{$camera->id}", 'eyes front'))->toBeNull();
        Http::assertSent(fn (Request $request): bool => $request->url() === 'http://127.0.0.1:9281/say' && $request['text'] === 'eyes front' && $request['token'] === 'hud');
    });
});
