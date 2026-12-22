<?php

use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Avatars\AvatarResource;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Avatars\Pages\AvatarViewer;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Avatars\Pages\EditAvatar;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;
use Magicoli\AssistantMcpEngine\Tests\Fixtures\User;

/** A fake eyes host with one viewer, Nelly's ($self: her own camera, no HUD), one kiosk and a short command list. */
function fakeEyes(bool $self = false): void
{
    $file = tempnam(sys_get_temp_dir(), 'eyes');
    file_put_contents($file, "eyes-secret\n");
    config(['assistant-mcp-engine.eyes.url' => 'http://eyes.test', 'assistant-mcp-engine.eyes.token_file' => $file]);

    Http::fake([
        'http://eyes.test/viewers.json' => Http::response(['viewers' => [['id' => 'nelly', 'name' => 'Nelly', 'who' => 'Nelly-Turing', 'self' => $self]], 'kiosks' => [['id' => 'sade', 'name' => 'Sade']]]),
        'http://eyes.test/commands.json' => Http::response(['groups' => [['title' => '', 'buttons' => [
            ['id' => 'mine', 'label' => ['en' => 'MY EYES', 'fr' => 'MES YEUX'], 'command' => 'eyes mine'],
            ['id' => 'walk', 'label' => ['en' => 'WALK', 'fr' => 'MARCHE'], 'toggle' => ['eyes walk on', 'eyes walk off']],
            ['id' => 'face', 'label' => ['en' => 'FACE', 'fr' => 'VISAGE'], 'command' => 'eyes face', 'self' => true],
        ]], ['title' => 'DISTANCE', 'buttons' => [
            ['id' => 'closer', 'label' => ['en' => 'CLOSER', 'fr' => 'PLUS PRÈS'], 'command' => 'eyes closer'],
        ]]]]),
        'http://eyes.test/v/nelly/last/hud.json' => Http::response(['token' => 'hud-token']),
        'http://eyes.test/v/nelly/api/say' => Http::response([]),
        'http://eyes.test/kiosk/sade/shown' => Http::response(['viewer' => 'nelly', 'on' => true]),
        'http://eyes.test/kiosk/sade/*' => Http::response([]),
    ]);
}

/** Signs in the owner of an assistant whose avatar is Nelly Turing, on the panel. */
function nellyOwner(string $first = 'Nelly', string $last = 'Turing'): AssistantAvatar
{
    $owner = User::factory()->create();
    $avatar = AssistantAvatar::factory()->for(Assistant::factory()->create(['owner_id' => $owner->id]))
        ->create(['first_name' => $first, 'last_name' => $last]);

    test()->actingAs($owner);
    Filament::setCurrentPanel(Filament::getPanel('app'));
    Filament::setTenant($avatar->assistant);

    return $avatar;
}

describe('the viewer of an avatar', function () {
    test('opens for the avatar that has one, with its live view, and not for another', function () {
        fakeEyes();
        $nelly = nellyOwner();
        $other = AssistantAvatar::factory()->for($nelly->assistant)->create(['first_name' => 'Gudz', 'last_name' => 'Agent']);

        Livewire::test(AvatarViewer::class, ['record' => $nelly->getKey()])
            ->assertOk()
            ->assertSee('/eyes/v/nelly/vnc.html?path=eyes%2Fv%2Fnelly%2Fwebsockify', false)
            ->assertSee('view_only=1', false)
            ->callAction('control')
            ->assertSee('view_only=0', false);

        expect(AvatarViewer::canAccess(['record' => $other]))->toBeFalse()
            ->and(AvatarViewer::canAccess(['record' => $nelly]))->toBeTrue();
    });

    test('is closed without the token, and to anyone but the administrator', function () {
        $nelly = nellyOwner();
        fakeEyes();
        config(['assistant-mcp-engine.eyes.token_file' => null]);

        expect(AvatarViewer::canAccess(['record' => $nelly]))->toBeFalse();

        fakeEyes();
        test()->actingAs(User::factory()->create());

        expect(AvatarViewer::canAccess(['record' => $nelly]))->toBeFalse();
    });

    test('sends the HUD commands, a toggle in turn, with the HUD token', function () {
        fakeEyes();
        $nelly = nellyOwner();
        $command = fn (string $id): TestAction => TestAction::make("command_{$id}")->schemaComponent('commands_0', schema: 'content');

        Livewire::test(AvatarViewer::class, ['record' => $nelly->getKey()])
            ->callAction($command('mine'))
            ->callAction($command('walk'))
            ->callAction($command('walk'))
            ->assertNotified();

        $said = collect(Http::recorded())->map(fn (array $pair): Request => $pair[0])
            ->filter(fn (Request $request): bool => str_ends_with($request->url(), '/api/say'));

        expect($said->map(fn (Request $request): string => $request['text'])->values()->all())->toBe(['eyes mine', 'eyes walk on', 'eyes walk off'])
            ->and($said->every(fn (Request $request): bool => $request['token'] === 'hud-token' && $request->hasHeader('Authorization', 'Bearer eyes-secret')))->toBeTrue();
    });

    test('shows only the commands a viewer without the HUD carries out', function () {
        fakeEyes(self: true);
        $nelly = nellyOwner();

        Livewire::test(AvatarViewer::class, ['record' => $nelly->getKey()])
            ->assertSee('FACE')
            ->assertDontSee('MY EYES')
            ->assertDontSee('DISTANCE');
    });

    test('shows every command to a viewer that wears the HUD', function () {
        fakeEyes();
        $nelly = nellyOwner();

        Livewire::test(AvatarViewer::class, ['record' => $nelly->getKey()])
            ->assertSee('FACE')
            ->assertSee('MY EYES')
            ->assertSee('DISTANCE');
    });

    test('chooses what the kiosk screen shows, and switches it off', function () {
        fakeEyes();
        $nelly = nellyOwner();

        Livewire::test(AvatarViewer::class, ['record' => $nelly->getKey()])
            ->assertSet('kiosk.sade', ['viewer' => 'nelly', 'on' => true])
            ->set('kiosk.sade.on', false);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'http://eyes.test/kiosk/sade/power' && $request['on'] === false);
    });

    test('is one click from the sidebar, in the OpenSim group beside the avatar', function () {
        fakeEyes();
        $nelly = nellyOwner();
        $items = collect(AvatarResource::getNavigationItems());

        expect($items->map(fn ($item): array => [$item->getGroup(), $item->getLabel(), $item->getUrl()])->all())->toBe([
            ['OpenSim', 'Avatar', AvatarResource::getUrl()],
            ['OpenSim', 'Viewer', AvatarResource::getUrl('viewer', ['record' => $nelly])],
        ])->and($items->map->isActive()->all())->toBe([false, false]);

        Livewire::test(EditAvatar::class, ['record' => $nelly->getKey()])->assertDontSee('fi-page-sub-navigation', false);

        return $nelly;
    });

    test('is not in the sidebar of an avatar without a viewer', function () {
        fakeEyes();
        nellyOwner('Gudz', 'Agent');

        expect(collect(AvatarResource::getNavigationItems())->map->getLabel()->all())->toBe(['Avatar']);
    });
});

describe('the live view in the browser', function () {
    test('is allowed to the administrator of the avatar with that viewer only', function () {
        fakeEyes();
        nellyOwner();
        $ask = fn (string $uri) => $this->get(route('assistant-mcp-engine.eyes.auth'), ['X-Forwarded-Uri' => $uri]);

        $ask('/eyes/v/nelly/vnc.html?path=x')->assertNoContent();
        $ask('/eyes/v/nelly/websockify')->assertNoContent();
        $ask('/eyes/v/gudz/vnc.html')->assertForbidden();
        $ask('/eyes/kiosk/sade/show')->assertForbidden();
        $ask('/eyes/v/nelly/../../kiosk/sade/show')->assertForbidden();

        test()->actingAs(User::factory()->create());
        $ask('/eyes/v/nelly/vnc.html')->assertForbidden();
    });

    test('logs why it refuses, so a refusal in the browser can be traced', function () {
        fakeEyes();
        Log::spy();

        $this->get(route('assistant-mcp-engine.eyes.auth'), ['X-Forwarded-Uri' => '/eyes/v/nelly/vnc.html'])->assertForbidden();
        nellyOwner();
        $this->get(route('assistant-mcp-engine.eyes.auth'), ['X-Forwarded-Uri' => '/eyes/v/gudz/vnc.html'])->assertForbidden();

        Log::shouldHaveReceived('error')->withArgs(fn (string $message, array $context): bool => $context['reason'] === 'signed out' && $context['uri'] === '/eyes/v/nelly/vnc.html');
        Log::shouldHaveReceived('error')->withArgs(fn (string $message, array $context): bool => $context['reason'] === 'not this user\'s viewer' && $context['user'] !== null);
    });
});
