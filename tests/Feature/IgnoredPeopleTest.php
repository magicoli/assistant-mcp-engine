<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Tools\Request as ToolRequest;
use Magicoli\AssistantMcpEngine\Ai\Agents\PersonalAssistant;
use Magicoli\AssistantMcpEngine\Ai\InWorld\InWorldMessage;
use Magicoli\AssistantMcpEngine\Ai\Tools\ForgetPerson;
use Magicoli\AssistantMcpEngine\Jobs\ErasePerson;
use Magicoli\AssistantMcpEngine\Jobs\ShareIgnoredPeople;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatarConversation;
use Magicoli\AssistantMcpEngine\Models\AssistantIgnoredPerson;
use Magicoli\AssistantMcpEngine\Models\AssistantInWorldTurn;
use Magicoli\AssistantMcpEngine\Models\AssistantMemory;
use Magicoli\AssistantMcpEngine\Support\Ai\PersonTraces;

const WILMA = '77777777-2222-3333-4444-555555555555';
const BARNEY = '66666666-2222-3333-4444-555555555555';
const WILMA_NAME = 'Wilma.Stone @grid.example.org:8002';

beforeEach(function () {
    $this->withoutExceptionHandling([Illuminate\Validation\ValidationException::class]);
    [, $this->assistant] = assistantWithOwner();
    $this->avatar = AssistantAvatar::factory()->for($this->assistant)->create(['connector_url' => 'http://connector.test/mcp', 'first_name' => 'Betty', 'last_name' => 'Turing']);
    fakeConnector('http://connector.test/mcp');
    $this->token = $this->assistant->owner->createToken('connector', [AssistantAvatar::CONNECTOR_ABILITY, $this->avatar->connectorAbility()])->plainTextToken;

    $this->send = function (string $route, array $data): TestResponse {
        app('auth')->forgetGuards();

        return test()->withToken($this->token)->postJson("/api/assistants/{$this->assistant->slug}/avatars/{$this->avatar->id}/{$route}", $data);
    };
    $this->say = fn (string $text, string $channel = 'im', string $id = WILMA, string $name = WILMA_NAME): TestResponse => ($this->send)('messages', [
        'conversation' => $channel === 'im' ? "im-{$id}" : 'local', 'channel' => $channel, 'sender' => ['name' => $name, 'id' => $id], 'text' => $text,
    ]);
    $this->wrote = fn (): TestResponse => ($this->send)('ignored-people', ['person' => WILMA, 'language' => 'en']);
    $this->stored = fn (AssistantAvatarConversation $conversation): string => DB::table('agent_conversation_messages')
        ->where('conversation_id', $conversation->conversation_id)->orderBy('id')->get()->map(fn (object $row): string => $row->content.$row->steps)->implode("\n");
});

describe('someone who asks to be forgotten', function () {
    test('chooses between the past only and being ignored too, and gets the answer as it is written', function (bool $ignore, string $key) {
        Queue::fake([ErasePerson::class]);
        PersonalAssistant::fake([new ToolCall('call-1', 'forget_person', ['ignore_from_now_on' => $ignore, 'language' => 'fr']), 'Bye!']);

        ($this->say)('Oublie-moi.')->assertOk()->assertJson(['status' => 'ok', 'reply' => __("avatars.in_world.{$key}", locale: 'fr')]);

        expect(AssistantIgnoredPerson::ignores(WILMA, $this->assistant->owner_id))->toBe($ignore);
        Queue::assertPushed(ErasePerson::class, fn (ErasePerson $job): bool => $job->personId === WILMA);
    })->with(['past only' => [false, 'forgotten'], 'ignored too' => [true, 'ignored']]);

    test('in a language without a text of ours, the assistant says it', function () {
        Queue::fake([ErasePerson::class]);
        $result = (string) (new ForgetPerson(WILMA, WILMA_NAME))->handle(new ToolRequest(['ignore_from_now_on' => false, 'language' => 'cy']));

        expect(ForgetPerson::sent($result))->toBeNull()->and($result)->toContain(__('avatars.in_world.forgotten', locale: 'en'));
    });

    test('is a visitor: neither the handler nor a colleague has the tool', function () {
        $tools = fn (string $name, bool $handler = false): array => collect((new PersonalAssistant($this->assistant->owner, $this->assistant,
            new InWorldMessage($this->avatar, 'local', 'local', $name, WILMA, 'Hi', fromHandler: $handler)))->tools())
            ->filter(fn (object $tool): bool => $tool instanceof ForgetPerson)->all();

        expect($tools(WILMA_NAME))->toHaveCount(1)
            ->and($tools('Betty Turing'))->toBeEmpty()
            ->and($tools('Betty.Turing @grid.example.org:8002'))->toBeEmpty()
            ->and($tools('Fred Stone', handler: true))->toBeEmpty();
    });
});

describe('someone ignored', function () {
    test('is in the list of every connector, at once and with its tools', function () {
        AssistantIgnoredPerson::ignore(strtoupper(WILMA), WILMA_NAME);

        Http::assertSent(fn (Request $request): bool => ($request->data()['params']['name'] ?? null) === ShareIgnoredPeople::TOOL
            && $request->data()['params']['arguments'] === ['people' => [['id' => WILMA, 'name' => WILMA_NAME]]]);
        app('auth')->forgetGuards();
        $this->withToken($this->token)->getJson("/api/assistants/{$this->assistant->slug}/avatars/{$this->avatar->id}/tools")->assertOk()->assertJson(['ignored' => [['id' => WILMA, 'name' => WILMA_NAME]]]);
    });

    test('is not heard, whatever the connector: no model, nothing kept of their words', function () {
        AssistantIgnoredPerson::ignore(WILMA, WILMA_NAME);
        PersonalAssistant::fake()->preventStrayPrompts();

        ($this->say)('My secret garden.', 'local')->assertOk()->assertJson(['reply' => '%not_for_me%']);
        ($this->send)('messages', ['conversation' => 'local', 'channel' => 'local', 'sender' => ['name' => WILMA_NAME, 'id' => WILMA], 'text' => 'My secret garden.', 'delivery' => 'push', 'id' => 'm1'])->assertStatus(202);

        PersonalAssistant::assertNeverPrompted();
        expect(json_encode(AssistantInWorldTurn::all()))->not->toContain('secret garden');
    });

    test('a private message is answered by a warning, the next one lifts it', function () {
        AssistantIgnoredPerson::ignore(WILMA, WILMA_NAME);
        $warning = ['ignored' => true, 'say' => __('avatars.in_world.ignored_warning', locale: 'en')];

        ($this->wrote)()->assertOk()->assertExactJson($warning);
        ($this->wrote)()->assertExactJson(['ignored' => true, 'say' => '']);
        $this->travel(25)->hours();
        ($this->wrote)()->assertExactJson($warning);
        $this->travel(1)->minutes();
        ($this->wrote)()->assertExactJson(['ignored' => false, 'say' => '']);

        PersonalAssistant::fake(['Hello again!']);
        ($this->say)('Hi!')->assertJson(['reply' => 'Hello again!']);
    });

    test('a connector that does not know it yet gets the same answers', function () {
        AssistantIgnoredPerson::ignore(WILMA, WILMA_NAME);
        PersonalAssistant::fake(['Hello again!']);

        ($this->say)('Hi!')->assertJson(['reply' => __('avatars.in_world.ignored_warning')]);
        PersonalAssistant::assertNeverPrompted();
        $this->travel(1)->minutes();
        ($this->say)('Hi!')->assertJson(['reply' => 'Hello again!']);
    });
});

describe('what is erased', function () {
    test('their memory, their conversations and their part of the shared ones, nothing of the others', function () {
        $this->travelTo('2027-01-01 12:00');
        PersonalAssistant::fake(['Your garden sounds lovely.', 'A garden, here?', 'Hello Barney.', 'Nice car.']);
        AssistantMemory::rememberPerson($this->assistant, WILMA, WILMA_NAME, 'Has a garden.');
        AssistantMemory::rememberPerson($this->assistant, WILMA, WILMA_NAME, 'Likes roses.');
        AssistantMemory::rememberPerson($this->assistant, BARNEY, 'Barney Rubble', 'Has a car.');
        ($this->say)('I have a garden.');
        ($this->say)('I have a garden here.', 'local');
        ($this->say)('Hello.', 'local', BARNEY, 'Barney Rubble');
        ($this->send)('messages', ['conversation' => 'local', 'channel' => 'local', 'sender' => ['name' => 'Barney Rubble', 'id' => BARNEY], 'text' => 'I have a car.',
            'context' => "Recent local chat, oldest first:\n- ".WILMA_NAME.": Roses are red.\n- Fred Stone: Yabba."]);
        $local = AssistantAvatarConversation::where('key', 'local')->sole();
        $local->update(['summary' => "- Wilma Stone has a garden. Barney has a car.\n- Wilma likes roses.\n- Fred sings."]);
        expect(($this->stored)($local))->toContain('garden', 'Roses');

        (new ErasePerson(WILMA, WILMA_NAME))->handle();

        expect(AssistantMemory::whereNotNull('person_id')->pluck('person_id')->all())->toBe([BARNEY])
            ->and(AssistantAvatarConversation::pluck('key')->all())->toBe(['local'])
            ->and(DB::table('agent_conversations')->count())->toBe(1)
            ->and(DB::table('assistant_memory_revisions')->count())->toBe(0)
            ->and(($this->stored)($local))->not->toContain('garden', 'Roses', 'Wilma', WILMA)->toContain('Hello Barney.', 'I have a car.', 'Nice car.', 'Yabba.')
            ->and($local->refresh()->summary)->toBe("Barney has a car.\n- Fred sings.")
            ->and($local->turn_owner)->toBeNull();
        Http::assertSent(fn (Request $request): bool => ($request->data()['params']['arguments'] ?? null) === ['people' => [], 'forgotten' => [['id' => WILMA, 'name' => WILMA_NAME]]]);
    });

    test('a conversation in use waits, the others do not', function () {
        PersonalAssistant::fake(['Ok.', 'Ok.']);
        ($this->say)('I have a garden.');
        ($this->say)('I have a garden here.', 'local');
        $local = AssistantAvatarConversation::where('key', 'local')->sole();
        $local->claim('a turn');

        $job = (new ErasePerson(WILMA, WILMA_NAME))->withFakeQueueInteractions();
        $job->handle();

        $job->assertReleased(30);
        expect(AssistantAvatarConversation::pluck('key')->all())->toBe(['local'])->and(($this->stored)($local))->toContain('garden');

        $local->releaseClaim('a turn');
        $job->handle();
        expect(($this->stored)($local))->not->toContain('garden');
    });

    test('a message held with others goes alone', function () {
        $held = config('prompts.in_world_held')."\n\n[local] Barney Rubble (".BARNEY."):\nYabba.\n\n[local] ".WILMA_NAME.' ('.WILMA."):\nRoses.\n\n".config('prompts.in_world_now')."\n\n[local] Barney Rubble (".BARNEY."):\nDabba, Wilma Stone!";
        $left = (new PersonTraces(WILMA, WILMA_NAME))->without($held);

        expect($left)->toContain('Yabba.', 'Dabba, someone!')->not->toContain('Roses', 'Wilma');
    });

    test('a word that only looks like the name stays', function () {
        $traces = new PersonTraces(WILMA, 'Way Forest');

        expect($traces->unnamed('The way is long, Way Forester. Way Forest left.'))->toBe('The way is long, Way Forester. someone left.');
    });

    test('the name also goes from a tool result kept inside JSON', function () {
        // As the connector writes it: quotes inside a string are \u0022.
        $steps = json_encode([['result' => '{"message":"{\u0022name\u0022:\u0022Way Forest\u0022}"}']]);
        $left = (new PersonTraces(WILMA, 'Way Forest'))->unnamed($steps);

        expect($left)->not->toContain('Way Forest')
            ->and(json_decode(json_decode(json_decode($left, true)[0]['result'], true)['message'], true))->toBe(['name' => 'someone']);
    });
});
