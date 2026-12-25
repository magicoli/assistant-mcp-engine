<?php

use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;
use Magicoli\AssistantMcpEngine\Filament\App\Pages\Viewer;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Avatars\AvatarResource;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;
use Magicoli\AssistantMcpEngine\Tests\Fixtures\User;

/** A fake eyes host with Gudz's viewer and Nelly's ($self: her own camera, no HUD), one kiosk showing Nelly, and a short command list. */
function fakeEyes(bool $self = false): void
{
    $file = tempnam(sys_get_temp_dir(), 'eyes');
    file_put_contents($file, "eyes-secret\n");
    config(['assistant-mcp-engine.eyes.url' => 'http://eyes.test', 'assistant-mcp-engine.eyes.token_file' => $file]);

    Http::fake([
        'http://eyes.test/viewers.json' => Http::response(['viewers' => [['id' => 'gudz', 'name' => 'Gudz Eyes', 'who' => 'Gudz-Turing'], ['id' => 'nelly', 'name' => 'Nelly', 'who' => 'Nelly-Turing', 'self' => $self]], 'kiosks' => [['id' => 'sade', 'name' => 'Sade']]]),
        'http://eyes.test/commands.json' => Http::response(['groups' => [['title' => '', 'buttons' => [
            ['id' => 'mine', 'label' => ['en' => 'MY EYES', 'fr' => 'MES YEUX'], 'command' => 'eyes mine'],
            ['id' => 'walk', 'label' => ['en' => 'WALK', 'fr' => 'MARCHE'], 'toggle' => ['eyes walk on', 'eyes walk off']],
            ['id' => 'face', 'label' => ['en' => 'FACE', 'fr' => 'VISAGE'], 'command' => 'eyes face', 'self' => true],
        ]], ['title' => 'DISTANCE', 'buttons' => [
            ['id' => 'closer', 'label' => ['en' => 'CLOSER', 'fr' => 'PLUS PRÈS'], 'command' => 'eyes closer'],
        ]]]]),
        'http://eyes.test/v/*/last/hud.json' => Http::response(['token' => 'hud-token']),
        'http://eyes.test/v/*/api/say' => Http::response([]),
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

/** Signs in an app administrator, on the panel of an assistant that has no avatar. */
function appAdmin(): User
{
    $admin = User::factory()->create();
    $admin->forceFill(['is_admin' => true])->save();

    test()->actingAs($admin);
    Filament::setCurrentPanel(Filament::getPanel('app'));
    Filament::setTenant(Assistant::factory()->create(['owner_id' => $admin->id]));

    return $admin;
}

describe('the viewer page', function () {
    test('lists the viewers of the user\'s bots and opens one, with its live view', function () {
        fakeEyes();
        nellyOwner();

        expect(Viewer::canAccess())->toBeTrue();

        Livewire::test(Viewer::class)
            ->assertOk()
            ->assertSet('viewer', 'nelly')
            ->assertSee('/eyes/v/nelly/vnc.html?path=eyes%2Fv%2Fnelly%2Fwebsockify', false)
            ->assertSee('view_only=1', false)
            ->assertDontSee('Gudz Eyes')
            ->callAction('control')
            ->assertSee('view_only=0', false);
    });

    test('shows every viewer to an app administrator, one per sub-navigation item', function () {
        fakeEyes();
        appAdmin();

        $page = Livewire::withQueryParams(['viewer' => 'gudz'])->test(Viewer::class)
            ->assertOk()
            ->assertSee('/eyes/v/gudz/vnc.html', false);

        expect(collect($page->instance()->getSubNavigation())->map(fn ($item): array => [$item->getLabel(), $item->isActive()])->all())
            ->toBe([['Gudz Eyes', true], ['Nelly', false]]);
    });

    test('is closed without the token, to a user without a bot that has one, and on a viewer not theirs', function () {
        fakeEyes();
        nellyOwner();

        Livewire::withQueryParams(['viewer' => 'gudz'])->test(Viewer::class)->assertNotFound();

        config(['assistant-mcp-engine.eyes.token_file' => null]);
        expect(Viewer::canAccess())->toBeFalse();

        fakeEyes();
        nellyOwner('Gudule', 'Lapointe');
        expect(Viewer::canAccess())->toBeFalse();
    });

    test('sends the HUD commands, a toggle in turn, with the HUD token', function () {
        fakeEyes();
        nellyOwner();
        $command = fn (string $id): TestAction => TestAction::make("command_{$id}")->schemaComponent('commands_0', schema: 'content');

        Livewire::test(Viewer::class)
            ->callAction($command('mine'))
            ->callAction($command('walk'))
            ->callAction($command('walk'))
            ->assertNotified();

        $said = collect(Http::recorded())->map(fn (array $pair): Request => $pair[0])
            ->filter(fn (Request $request): bool => str_ends_with($request->url(), '/api/say'));

        expect($said->map(fn (Request $request): string => $request['text'])->values()->all())->toBe(['eyes mine', 'eyes walk on', 'eyes walk off'])
            ->and($said->every(fn (Request $request): bool => str_starts_with($request->url(), 'http://eyes.test/v/nelly/')
                && $request['token'] === 'hud-token' && $request->hasHeader('Authorization', 'Bearer eyes-secret')))->toBeTrue();
    });

    test('shows only the commands a viewer without the HUD carries out', function () {
        fakeEyes(self: true);
        nellyOwner();

        Livewire::test(Viewer::class)
            ->assertSee('FACE')
            ->assertDontSee('MY EYES')
            ->assertDontSee('DISTANCE');
    });

    test('shows every command to a viewer that wears the HUD', function () {
        fakeEyes();
        nellyOwner();

        Livewire::test(Viewer::class)
            ->assertSee('FACE')
            ->assertSee('MY EYES')
            ->assertSee('DISTANCE');
    });

    test('takes the viewer it shows off the kiosk screen', function () {
        fakeEyes();
        nellyOwner();

        Livewire::test(Viewer::class)
            ->assertSet('kiosk.sade', true)
            ->set('kiosk.sade', false);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'http://eyes.test/kiosk/sade/power' && $request['on'] === false);
        Http::assertNotSent(fn (Request $request): bool => $request->url() === 'http://eyes.test/kiosk/sade/show');
    });

    test('sends another viewer to the kiosk screen and switches it on', function () {
        fakeEyes();
        appAdmin();

        Livewire::withQueryParams(['viewer' => 'gudz'])->test(Viewer::class)
            ->assertSet('kiosk.sade', false)
            ->set('kiosk.sade', true);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'http://eyes.test/kiosk/sade/show' && $request['viewer'] === 'gudz');
        Http::assertSent(fn (Request $request): bool => $request->url() === 'http://eyes.test/kiosk/sade/power' && $request['on'] === true);
    });

    test('is one click from the sidebar, in the OpenSim group beside the avatar', function () {
        fakeEyes();
        nellyOwner();

        expect(Viewer::getNavigationGroup())->toBe('OpenSim')
            ->and(Viewer::getNavigationLabel())->toBe('Viewer')
            ->and(collect(AvatarResource::getNavigationItems())->map->getLabel()->all())->toBe(['Avatar']);
    });
});

describe('the live view in the browser', function () {
    test('is allowed on the user\'s own viewers only', function () {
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

        appAdmin();
        $ask('/eyes/v/gudz/vnc.html')->assertNoContent();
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

/** Nelly's owner signed in, her viewer announced by her connector ($viewer overrides the announcement). */
function announcedNelly(array $viewer = []): AssistantAvatar
{
    $avatar = nellyOwner();
    $token = $avatar->assistant->owner->createToken('connector', [AssistantAvatar::CONNECTOR_ABILITY, $avatar->connectorAbility()]);

    app('auth')->forgetGuards();
    test()->withToken($token->plainTextToken)
        ->putJson("/api/assistants/{$avatar->assistant->slug}/avatars/{$avatar->id}/viewer", [...[
            'self' => true,
            'live' => '127.0.0.1:6380',
            'door' => '127.0.0.1:9381',
            'commands' => [['title' => '', 'buttons' => [['id' => 'face', 'label' => ['en' => 'FACE'], 'command' => 'eyes face', 'self' => true]]]],
        ], ...$viewer])
        ->assertNoContent();

    app('auth')->forgetGuards();
    app('auth')->shouldUse('web');
    test()->flushHeaders()->actingAs($avatar->assistant->owner, 'web');

    return $avatar->fresh();
}

describe('a viewer that announces itself', function () {
    test('its connector announces it; another token, a disabled avatar or an address elsewhere is refused', function () {
        $avatar = announcedNelly();
        $url = "/api/assistants/{$avatar->assistant->slug}/avatars/{$avatar->id}/viewer";

        expect($avatar->viewer)->toMatchArray(['self' => true, 'live' => '127.0.0.1:6380', 'door' => '127.0.0.1:9381'])
            ->and($avatar->viewer_seen_at)->not->toBeNull();

        $token = $avatar->assistant->owner->createToken('connector', [AssistantAvatar::CONNECTOR_ABILITY, $avatar->connectorAbility()])->plainTextToken;
        app('auth')->forgetGuards();
        $this->withToken($token)->putJson($url, ['live' => '10.0.0.5:6380'])->assertUnprocessable();
        app('auth')->forgetGuards();
        $this->withToken($token)->putJson($url, ['live' => 'http://127.0.0.1:6380'])->assertUnprocessable();

        app('auth')->forgetGuards();
        $this->withToken($avatar->assistant->owner->createToken('profile', ['view'])->plainTextToken)->putJson($url, ['live' => '127.0.0.1:6380'])->assertForbidden();

        $avatar->update(['enabled' => false]);
        app('auth')->forgetGuards();
        $this->withToken($token)->putJson($url, ['live' => '127.0.0.1:6380'])->assertForbidden();
    });

    test('shows on the viewer page without any eyes host, with its own commands', function () {
        $avatar = announcedNelly();

        expect(Viewer::canAccess())->toBeTrue();

        Livewire::test(Viewer::class)
            ->assertOk()
            ->assertSet('viewer', "avatar-{$avatar->id}")
            ->assertSee("/eyes/v/avatar-{$avatar->id}/vnc.html?path=eyes%2Fv%2Favatar-{$avatar->id}%2Fwebsockify", false)
            ->assertSee('FACE');
    });

    test('goes off the page once it stops announcing', function () {
        announcedNelly();

        $this->travel(11)->minutes();

        expect(Viewer::canAccess())->toBeFalse();
    });

    test('takes the place of the eyes host\'s entry for the same avatar', function () {
        fakeEyes();
        $avatar = announcedNelly();
        appAdmin();

        $page = Livewire::test(Viewer::class);

        expect(collect($page->instance()->getSubNavigation())->map->getLabel()->all())->toBe(['Nelly Turing', 'Gudz Eyes'])
            ->and($page->get('viewer'))->toBe("avatar-{$avatar->id}");
    });

    test('keeps the kiosk switch, under the eyes host\'s id of the same avatar', function () {
        fakeEyes();
        announcedNelly();

        Livewire::test(Viewer::class)
            ->assertSee('Sade')
            ->assertSet('kiosk.sade', true)
            ->set('kiosk.sade', false)
            ->set('kiosk.sade', true);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'http://eyes.test/kiosk/sade/show' && $request['viewer'] === 'nelly');
    });

    test('has no kiosk switch when the eyes host does not know its avatar', function () {
        $file = tempnam(sys_get_temp_dir(), 'eyes');
        file_put_contents($file, "eyes-secret\n");
        config(['assistant-mcp-engine.eyes.url' => 'http://eyes.test', 'assistant-mcp-engine.eyes.token_file' => $file]);
        Http::fake([
            'http://eyes.test/viewers.json' => Http::response(['viewers' => [], 'kiosks' => [['id' => 'sade', 'name' => 'Sade']]]),
            'http://eyes.test/kiosk/sade/shown' => Http::response(['viewer' => null, 'on' => false]),
        ]);
        announcedNelly();

        Livewire::test(Viewer::class)->assertDontSee('Sade');
    });

    test('gets its commands at its own door, with its HUD token', function () {
        $avatar = announcedNelly();
        Http::fake([
            'http://127.0.0.1:6380/last/hud.json' => Http::response(['token' => 'hud-token']),
            'http://127.0.0.1:9381/say' => Http::response([]),
        ]);

        Livewire::test(Viewer::class)
            ->callAction(TestAction::make('command_face')->schemaComponent('commands_0', schema: 'content'))
            ->assertNotified();

        Http::assertSent(fn (Request $request): bool => $request->url() === 'http://127.0.0.1:9381/say' && $request['text'] === 'eyes face' && $request['token'] === 'hud-token');
    });

    test('sends the browser\'s live view to its own address, for its users only', function () {
        $avatar = announcedNelly();
        $ask = fn (string $uri) => $this->get(route('assistant-mcp-engine.eyes.auth'), ['X-Forwarded-Uri' => $uri]);

        $ask("/eyes/v/avatar-{$avatar->id}/vnc.html")->assertNoContent()->assertHeader('X-Eyes-Upstream', '127.0.0.1:6380');

        test()->actingAs(User::factory()->create());
        $ask("/eyes/v/avatar-{$avatar->id}/vnc.html")->assertForbidden();
    });
});
