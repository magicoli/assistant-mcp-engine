<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Laravel\Ai\Tools\Request as ToolRequest;
use Magicoli\AssistantMcpEngine\Ai\Tools\ForgetPerson;
use Magicoli\AssistantMcpEngine\Jobs\ErasePerson;
use Magicoli\AssistantMcpEngine\Jobs\ShareIgnoredPeople;
use Magicoli\AssistantMcpEngine\Jobs\SyncGrid;
use Magicoli\AssistantMcpEngine\Jobs\TellGrid;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;
use Magicoli\AssistantMcpEngine\Models\AssistantGrid;
use Magicoli\AssistantMcpEngine\Models\AssistantIgnoredPerson;
use StandardWebhooks\Webhook;

const PEBBLES = '88888888-2222-3333-4444-555555555555';
const DINO = '99999999-2222-3333-4444-555555555555';
const GRID_API = 'https://grid.example.org/api/grids/bedrock/do-not-follow';

beforeEach(function () {
    Queue::fake();
    $this->freezeSecond();
    [, $this->assistant] = assistantWithOwner();
    [, $this->colleague] = assistantWithOwner();
    $this->owner = $this->assistant->owner_id;
    $this->other = $this->colleague->owner_id;
    $this->secret = 'whsec_'.base64_encode(str_repeat('s', 32));
    $this->grid = AssistantGrid::create(['slug' => 'bedrock', 'login_uri' => 'http://Grid.example.org:8002/', 'url' => 'https://grid.example.org/api/', 'key' => 'dnf_key', 'secret' => $this->secret, 'last_event' => 10, 'last_event_at' => now()->subDay()]);

    $this->person = fn (string $id = PEBBLES, string $name = 'Pebbles Stone', string $home = 'grid.example.org:8002'): array => ['avatar' => $id, 'home' => $home, 'name' => $name, 'scope' => 'server'];
    $this->tell = function (string $type, int $event, array $person = [], ?string $secret = null, ?string $at = null): TestResponse {
        $body = json_encode(['type' => $type, 'timestamp' => $at ?? now()->toIso8601ZuluString(), 'data' => ['event' => $event, 'grid' => 'bedrock', ...($person ?: ($this->person)())]]);
        $sent = time();

        return $this->call('POST', '/api/grids/bedrock/do-not-follow', content: $body, server: $this->transformHeadersToServerVars([
            'Content-Type' => 'application/json', 'webhook-id' => "dnf_x_{$event}", 'webhook-timestamp' => (string) $sent,
            'webhook-signature' => (new Webhook($secret ?? $this->secret))->sign("dnf_x_{$event}", $sent, $body),
        ]));
    };
    $this->list = fn (array $people, int $event): array => ['data' => array_map(fn (array $person): array => ['type' => 'do-not-follow', 'id' => $person['avatar'], 'attributes' => $person + ['since' => now()->subHour()->timestamp]], $people), 'meta' => ['total' => count($people), 'event' => $event]];
});

describe('a notice of the grid', function () {
    test('is applied to every assistant: ignored, forgotten, heard again', function () {
        ($this->tell)('person.ignore', 11)->assertNoContent();
        expect(AssistantIgnoredPerson::forConnectors($this->owner))->toBe([['id' => PEBBLES, 'name' => 'Pebbles Stone']])
            ->and(AssistantIgnoredPerson::ignores(PEBBLES, $this->other))->toBeTrue()
            ->and(AssistantIgnoredPerson::sole()->only('grid_id', 'scope'))->toBe(['grid_id' => $this->grid->id, 'scope' => 'server']);

        ($this->tell)('person.forget', 12)->assertNoContent();
        Queue::assertPushed(ErasePerson::class, fn (ErasePerson $job): bool => [$job->personId, $job->personName] === [PEBBLES, 'Pebbles Stone']);

        ($this->tell)('person.listen', 13)->assertNoContent();
        expect(AssistantIgnoredPerson::count())->toBe(0)->and($this->grid->refresh()->last_event)->toBe(13);
    });

    test('is never told back to the grid', function () {
        ($this->tell)('person.ignore', 11);
        ($this->tell)('person.forget', 12);

        Queue::assertNotPushed(TellGrid::class);
    });

    test('names a visitor of another grid as our avatars see them, and someone without a name by what is known', function () {
        ($this->tell)('person.forget', 11, ($this->person)(DINO, 'Dino Stone', 'other.example.org:8002'));
        ($this->tell)('person.forget', 12, ($this->person)(PEBBLES, ''));
        ($this->tell)('person.ignore', 13, ($this->person)(PEBBLES, ''));

        expect(Queue::pushed(ErasePerson::class)->pluck('personName')->all())->toBe(['Dino.Stone @other.example.org:8002', PEBBLES])
            ->and(AssistantIgnoredPerson::sole()->name)->toBe(PEBBLES);
    });

    test('is refused unless signed with the secret of the grid', function () {
        ($this->tell)('person.ignore', 11, secret: 'whsec_'.base64_encode('another secret, of someone else'))->assertUnauthorized();
        $this->postJson('/api/grids/bedrock/do-not-follow', [])->assertUnauthorized();
        $this->postJson('/api/grids/unknown/do-not-follow', [])->assertNotFound();

        expect(AssistantIgnoredPerson::count())->toBe(0);
    });

    test('said twice changes nothing the second time, one of a grid that started again does', function () {
        ($this->tell)('person.ignore', 11);
        ($this->tell)('person.listen', 12);
        ($this->tell)('person.ignore', 11)->assertNoContent();
        expect(AssistantIgnoredPerson::count())->toBe(0);

        $this->travel(1)->minutes();
        ($this->tell)('person.ignore', 1);
        expect(AssistantIgnoredPerson::count())->toBe(1);
    });

    test('of a type not known yet is taken, and left out', function () {
        ($this->tell)('person.dance', 11)->assertNoContent();

        expect(AssistantIgnoredPerson::count())->toBe(0)->and($this->grid->refresh()->last_event)->toBe(11);
    });

    test('that comes late does not undo what was asked here since', function () {
        $before = now()->subMinutes(10)->toIso8601ZuluString();
        AssistantIgnoredPerson::ignore(PEBBLES, 'Pebbles Stone');
        ($this->tell)('person.listen', 11, at: $before);

        expect(AssistantIgnoredPerson::ignores(PEBBLES, $this->owner))->toBeTrue();
    });
});

describe('a private message', function () {
    test('lifts it for the assistants of one owner, until the person asks again', function () {
        ($this->tell)('person.ignore', 11);
        $asked = now()->toIso8601ZuluString();
        AssistantIgnoredPerson::privateMessage(PEBBLES, $this->owner);
        $this->travel(1)->minutes();

        // The warning of one owner's assistants is not the one of the others.
        expect(AssistantIgnoredPerson::privateMessage(PEBBLES, $this->other))->toBe(__('avatars.in_world.ignored_warning'))
            ->and(AssistantIgnoredPerson::privateMessage(PEBBLES, $this->owner))->toBeNull()
            ->and(AssistantIgnoredPerson::forConnectors($this->owner))->toBe([])
            ->and(AssistantIgnoredPerson::ignores(PEBBLES, $this->other))->toBeTrue();
        Queue::assertNotPushed(TellGrid::class);

        // What they had asked before, told late.
        ($this->tell)('person.ignore', 12, at: $asked);
        expect(AssistantIgnoredPerson::ignores(PEBBLES, $this->owner))->toBeFalse();

        $this->travel(1)->minutes();
        Queue::fake();
        ($this->tell)('person.ignore', 13);
        expect(AssistantIgnoredPerson::ignores(PEBBLES, $this->owner))->toBeTrue();
        Queue::assertPushed(ShareIgnoredPeople::class);
    });
});

describe('what someone asks an assistant', function () {
    test('is passed on to the grid of its avatar only, to forget or to ignore', function () {
        $forget = fn (string $login, bool $ignore, array $more = []) => (new ForgetPerson(PEBBLES, 'Pebbles Stone', $login))->handle(new ToolRequest(['ignore_from_now_on' => $ignore, 'language' => 'en', ...$more]));
        $forget('http://elsewhere.example.org:8002', true);
        Queue::assertNotPushed(TellGrid::class);

        $forget('http://grid.example.org:8002', false);
        $forget('grid.example.org:8002', true, ['only_here' => true]);
        Http::fake([GRID_API.'*' => Http::response([], 202)]);
        Queue::pushed(TellGrid::class)->each(fn (TellGrid $job) => $job->handle());

        expect(Http::recorded()->map(fn (array $pair): array => [$pair[0]->method(), $pair[0]->url(), $pair[0]->data()['data']['attributes'], $pair[0]->header('Authorization')])->all())->toBe([
            ['POST', GRID_API.'/erasures', ['avatar' => PEBBLES, 'scope' => 'server'], ['Bearer dnf_key']],
            ['POST', GRID_API, ['avatar' => PEBBLES, 'scope' => 'app'], ['Bearer dnf_key']],
        ])->and(AssistantIgnoredPerson::sole()->only('grid_id', 'scope'))->toBe(['grid_id' => $this->grid->id, 'scope' => 'app']);
    });

    test('is asked again of a grid that does not answer, not of one that does not know the person', function (int $status, bool $again) {
        Http::fake([GRID_API => Http::response([], $status)]);
        $job = (new TellGrid($this->grid->id, PEBBLES, true))->withFakeQueueInteractions();
        $job->handle();

        $again ? $job->assertReleased() : $job->assertNotReleased();
    })->with(['down' => [503, true], 'key refused' => [401, true], 'unknown there' => [404, false]]);
});

describe('after an outage', function () {
    test('what was missed is read, page after page', function () {
        $event = fn (int $number, string $type, string $id): array => ['attributes' => ['type' => $type, 'timestamp' => now()->toIso8601ZuluString(), 'event' => $number, 'grid' => 'bedrock', ...($this->person)($id)]];
        Http::fake([GRID_API.'/events*' => Http::sequence()
            ->push(['data' => [$event(11, 'person.ignore', PEBBLES), $event(12, 'person.forget', PEBBLES)], 'meta' => ['event' => 12, 'more' => true, 'complete' => true]])
            ->push(['data' => [$event(14, 'person.ignore', DINO)], 'meta' => ['event' => 15, 'more' => false, 'complete' => true]])]);
        $this->grid->sync();

        expect(Http::recorded()->map(fn (array $pair): string => $pair[0]->url())->all())->toBe([GRID_API.'/events?after=10', GRID_API.'/events?after=12'])
            ->and(AssistantIgnoredPerson::pluck('person_id')->all())->toBe([PEBBLES, DINO])
            ->and($this->grid->refresh()->last_event)->toBe(15);
        Queue::assertPushed(ErasePerson::class, 1);
    });

    test('when some of it is gone, the whole list is: who left it is heard again, unless asked here', function () {
        $this->travel(-1)->hours();
        AssistantIgnoredPerson::ignore(DINO, 'Dino Stone', ['grid_id' => $this->grid->id]);
        AssistantIgnoredPerson::ignore('77777777-0000-4000-8000-000000000000', 'Asked Here');
        $this->travelBack();
        Http::fake([
            GRID_API.'/events*' => Http::response(['data' => [], 'meta' => ['event' => 40, 'more' => false, 'complete' => false]]),
            GRID_API => Http::response(($this->list)([($this->person)()], 40)),
        ]);
        $this->grid->sync();

        expect(AssistantIgnoredPerson::orderBy('name')->pluck('name')->all())->toBe(['Asked Here', 'Pebbles Stone'])
            ->and($this->grid->refresh()->last_event)->toBe(40);
    });

    test('a grid whose database started again is read from its first event', function () {
        Http::fake([
            GRID_API.'/events?after=10' => Http::response(['data' => [], 'meta' => ['event' => 2, 'more' => false, 'complete' => false]]),
            GRID_API.'/events?after=0' => Http::response(['data' => [['attributes' => ['type' => 'person.forget', 'timestamp' => now()->toIso8601ZuluString(), 'event' => 1, 'grid' => 'bedrock', ...($this->person)()]]], 'meta' => ['event' => 2, 'more' => false, 'complete' => true]]),
            GRID_API => Http::response(($this->list)([], 2)),
        ]);
        $this->grid->sync();

        Queue::assertPushed(ErasePerson::class, 1);
        expect($this->grid->refresh()->last_event)->toBe(2);
    });

    test('it is read when a connector of the grid comes, once an hour at most', function () {
        $avatar = AssistantAvatar::factory()->for($this->assistant)->create(['login_uri' => 'http://grid.example.org:8002']);
        $token = $this->assistant->owner->createToken('connector', [AssistantAvatar::CONNECTOR_ABILITY, $avatar->connectorAbility()])->plainTextToken;
        $come = fn () => $this->withToken($token)->getJson("/api/assistants/{$this->assistant->slug}/avatars/{$avatar->id}/tools")->assertOk();
        $come();
        $come();
        Queue::assertPushed(SyncGrid::class, 1);

        $this->travel(61)->minutes();
        $come();
        Queue::assertPushed(SyncGrid::class, 2);
    });
});

describe('the command', function () {
    test('connects a grid, reads its list, and shows neither the key nor the secret', function () {
        Http::fake(['https://new.example.org/api/grids/new/do-not-follow' => Http::response(($this->list)([($this->person)()], 7))]);
        $this->artisan('assistant:grid', ['grid' => 'new', '--url' => 'https://new.example.org/api', '--login-uri' => 'http://new.example.org:8002'])
            ->expectsQuestion('Key', 'dnf_new')->expectsQuestion('Secret', $this->secret)
            ->expectsOutputToContain('/api/grids/new/do-not-follow')->doesntExpectOutputToContain('dnf_new')->assertSuccessful();

        $grid = AssistantGrid::firstWhere('slug', 'new');
        expect([$grid->last_event, $grid->key])->toBe([7, 'dnf_new'])
            ->and($grid->getRawOriginal('key'))->not->toContain('dnf_new')
            ->and(AssistantIgnoredPerson::sole()->grid_id)->toBe($grid->id);
        // Who asked to be ignored before we came: ignored, nothing more.
        Queue::assertNotPushed(ErasePerson::class);
    });

    test('sends no key in clear over the internet', function () {
        $this->artisan('assistant:grid', ['grid' => 'new', '--url' => 'http://new.example.org/api', '--login-uri' => 'http://new.example.org:8002'])->assertFailed();

        expect(AssistantGrid::count())->toBe(1);
    });

    test('leaves a grid: the people ignored stay so', function () {
        ($this->tell)('person.ignore', 11);
        $this->artisan('assistant:grid', ['grid' => 'bedrock', '--remove' => true])->assertSuccessful();

        expect(AssistantGrid::count())->toBe(0)->and(AssistantIgnoredPerson::sole()->grid_id)->toBeNull();
    });
});
