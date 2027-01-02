<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Responses\Data\ToolCall;
use Magicoli\AssistantMcpEngine\Ai\Agents\PersonalAssistant;
use Magicoli\AssistantMcpEngine\Ai\InWorld\TurnOutput;
use Magicoli\AssistantMcpEngine\Jobs\DeliverInWorldOutput;
use Magicoli\AssistantMcpEngine\Jobs\RunInWorldTurn;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatarConversation;
use Magicoli\AssistantMcpEngine\Models\AssistantInWorldTurn;

const PUSH_KEY = 'im-11111111-2222-3333-4444-555555555555';

/** An avatar whose connector asks for delivery "push", and its connector token. */
function pushAvatar(): array
{
    [, $assistant] = assistantWithOwner();
    $avatar = AssistantAvatar::factory()->for($assistant)->create(['connector_url' => 'http://connector.test/mcp']);
    fakeConnector('http://connector.test/mcp');

    return [$avatar, $assistant->owner->createToken('connector', [AssistantAvatar::CONNECTOR_ABILITY, $avatar->connectorAbility()])->plainTextToken];
}

function pushInWorld(AssistantAvatar $avatar, string $token, array $message = []): TestResponse
{
    app('auth')->forgetGuards();

    return test()->withToken($token)->postJson("/api/assistants/{$avatar->assistant->slug}/avatars/{$avatar->id}/messages", array_replace_recursive([
        'conversation' => PUSH_KEY,
        'channel' => 'im',
        'sender' => ['name' => 'Gudule Lapointe', 'id' => '11111111-2222-3333-4444-555555555555', 'handler' => true],
        'text' => 'Build the path.',
        'delivery' => 'push',
        'id' => 'msg-1',
    ], $message));
}

/** @return list<array<string, mixed>> the lines the connector got, in order */
function pushedLines(): array
{
    return Http::recorded(fn (Request $request): bool => ($request->data()['method'] ?? null) === 'tools/call'
        && ($request->data()['params']['name'] ?? null) === TurnOutput::TOOL)
        ->map(fn (array $pair): array => $pair[0]->data()['params']['arguments'])
        ->values()->all();
}

describe('a message handed to the queue', function () {
    test('is taken at once, answered on the queue, and its reply alone goes back to the connector', function () {
        [$avatar, $token] = pushAvatar();
        stepsAnthropic($avatar->assistant, [['Je trace le chemin.', 'get_status'], ['Le chemin est fait.']]);

        $turn = pushInWorld($avatar, $token)->assertStatus(202)->assertJson(['status' => 'queued'])->json('turn');

        expect(collect(pushedLines())->map(fn (array $line): array => array_intersect_key($line, array_flip(['turn', 'seq', 'type', 'text', 'reply', 'status', 'messages', 'conversation', 'channel'])))->all())->toBe([
            ['turn' => $turn, 'seq' => 1, 'conversation' => PUSH_KEY, 'channel' => 'im', 'type' => 'reply', 'reply' => 'Le chemin est fait.', 'status' => 'ok', 'messages' => ['msg-1']],
        ])->and(AssistantInWorldTurn::sole()->status)->toBe(AssistantInWorldTurn::DONE)
            ->and(AssistantAvatarConversation::sole()->turn_owner)->toBeNull();

        return $turn;
    });

    test('sent again with the same id, it gets the same turn and is never answered twice', function () {
        [$avatar, $token] = pushAvatar();
        PersonalAssistant::fake(['Ok.']);

        $first = pushInWorld($avatar, $token)->assertStatus(202)->json('turn');
        $again = pushInWorld($avatar, $token)->assertStatus(202)->json('turn');

        expect($again)->toBe($first)->and(AssistantInWorldTurn::count())->toBe(1);
        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, 'Build the path.'));
        expect(collect(pushedLines())->where('type', 'reply')->count())->toBe(1);
    });

    test('has no limit of its own: no tool is refused, however long the turn', function () {
        [$avatar, $token] = pushAvatar();
        config(['assistant-mcp-engine.in_world.tools_until' => 0, 'assistant-mcp-engine.in_world.answer_by' => 0]);
        PersonalAssistant::fake([new ToolCall('call-1', 'walk_to', ['x' => 1]), 'Arrivée.']);

        pushInWorld($avatar, $token)->assertStatus(202);

        Http::assertSent(fn (Request $request): bool => ($request->data()['params']['name'] ?? null) === 'walk_to');
        expect(collect(pushedLines())->last())->toMatchArray(['type' => 'reply', 'reply' => 'Arrivée.', 'status' => 'ok']);
        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->agent->maxSteps() === (int) config('assistant-mcp-engine.in_world.queued.max_steps'));
    });

    test('a failed model gets the excuse, as a failed reply with the provider\'s words for the connector', function () {
        [$avatar, $token] = pushAvatar();
        PersonalAssistant::fake(fn () => throw new RuntimeException('down'));

        pushInWorld($avatar, $token)->assertStatus(202);

        expect(collect(pushedLines())->last())->toMatchArray(['type' => 'reply', 'status' => 'failed', 'conversation' => PUSH_KEY, 'channel' => 'im'])
            ->and(collect(pushedLines())->last()['error'])->toContain('down')
            ->and(AssistantInWorldTurn::sole()->status)->toBe(AssistantInWorldTurn::FAILED);
    });

    test('PamCP\'s own excuse is marked as system, and the agent finds it in its thread next time', function () {
        [$avatar, $token] = pushAvatar();
        PersonalAssistant::fake(['Ok.', fn () => throw new RuntimeException('down')]);

        pushInWorld($avatar, $token, ['id' => 'msg-1'])->assertStatus(202);
        pushInWorld($avatar, $token, ['id' => 'msg-2', 'text' => 'Again.'])->assertStatus(202);

        expect(collect(pushedLines())->first())->not->toHaveKey('system')
            ->and(collect(pushedLines())->last())->toMatchArray(['status' => 'failed', 'system' => true]);
        $note = \Laravel\Ai\Models\ConversationMessage::query()->where('role', 'user')->latest('id')->value('content');
        expect($note)->toStartWith('[system] At ')->toContain('the system sent to Gudule Lapointe, in your name: «[auto] ')->toEndWith('You did not write it.');
    });

    test('the connector\'s own pamcp tools are never the model\'s', function () {
        [$avatar, $token] = pushAvatar();
        PersonalAssistant::fake(['Ok.']);

        pushInWorld($avatar, $token)->assertStatus(202);

        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => collect($prompt->agent->tools())
            ->every(fn ($tool): bool => ! method_exists($tool, 'name') || ! str_starts_with($tool->name(), 'pamcp_')));
    });
});

describe('while the conversation runs a turn', function () {
    test('a message is held, then answered with the next ones as soon as the turn ends', function () {
        [$avatar, $token] = pushAvatar();
        PersonalAssistant::fake(['Les deux sont notés.']);
        $conversation = $avatar->conversations()->create(['key' => PUSH_KEY]);
        $conversation->claim('other-worker');

        pushInWorld($avatar, $token, ['text' => 'First wish.', 'id' => 'msg-1'])->assertStatus(202);
        expect(AssistantInWorldTurn::sole()->status)->toBe(AssistantInWorldTurn::HELD)->and(pushedLines())->toBe([]);

        // The running turn ends: its job finds what was held and answers it, with what came after.
        $conversation->releaseClaim('other-worker');
        pushInWorld($avatar, $token, ['text' => 'Second wish.', 'id' => 'msg-2'])->assertStatus(202);

        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, 'First wish.')
            && str_ends_with($prompt->prompt, 'Second wish.'));
        expect(collect(pushedLines())->where('type', 'reply')->values()->all())->toHaveCount(1)
            ->and(collect(pushedLines())->last()['messages'])->toBe(['msg-1', 'msg-2'])
            ->and(AssistantInWorldTurn::pluck('status')->unique()->all())->toBe([AssistantInWorldTurn::DONE]);
    });

    test('a turn whose worker died frees its conversation once it gives no sign of life', function () {
        [$avatar, $token] = pushAvatar();
        PersonalAssistant::fake(['Me revoilà.']);
        $conversation = $avatar->conversations()->create(['key' => PUSH_KEY]);
        $conversation->claim('dead-worker');
        $conversation->update(['turn_beat_at' => now()->subSeconds(config('assistant-mcp-engine.in_world.queued.stale_after') + 1)]);

        expect($conversation->claimed())->toBeFalse();
        pushInWorld($avatar, $token)->assertStatus(202);

        expect(collect(pushedLines())->last())->toMatchArray(['type' => 'reply', 'reply' => 'Me revoilà.']);
    });

    test('a job run again after its worker died sends the reply it had written, with no new turn', function () {
        [$avatar] = pushAvatar();
        PersonalAssistant::fake();
        $conversation = $avatar->conversations()->create(['key' => PUSH_KEY]);
        $turn = AssistantInWorldTurn::create([
            'assistant_avatar_conversation_id' => $conversation->id, 'message_id' => 'msg-1', 'status' => AssistantInWorldTurn::RUNNING,
            'message' => ['key' => PUSH_KEY, 'channel' => 'im', 'sender_name' => 'Gudule Lapointe', 'text' => 'Build.', 'handler' => true],
            'outputs' => [['type' => 'reply', 'reply' => 'Fait.', 'status' => 'ok', 'seq' => 1, 'messages' => ['msg-1'], 'delivered' => false]],
        ]);
        $turn->update(['answered_by' => $turn->id]);

        (new RunInWorldTurn($turn->id))->handle(app(\Magicoli\AssistantMcpEngine\Ai\InWorld\InWorldTurn::class));

        PersonalAssistant::assertNeverPrompted();
        expect(pushedLines())->toHaveCount(1)->and($turn->fresh()->status)->toBe(AssistantInWorldTurn::DONE);
    });
});

describe('a background task', function () {
    test('started in an IM, it is announced once, and its result comes back by itself where it was asked', function () {
        [$avatar, $token] = pushAvatar();
        $assistant = $avatar->assistant;
        $glm = \Magicoli\AssistantMcpEngine\Models\AssistantAiModelOption::firstOrCreate(['provider' => 'hetzner', 'model' => 'zai-org/GLM-5.3-Flash'])->id;
        $assistant->update(['options' => ['ai' => ['models' => [modelRow('conversation', $glm), modelRow('task', $glm)]]]]);
        PersonalAssistant::fake([
            new ToolCall('call-1', 'start_task', ['brief' => 'A bench of 2 m at 120,130.']),
            'Je lance la construction du banc, je te dis quand il est prêt.',
            'Bench built at 120,130, 2 m, neo-deco.',
            'Ton banc est prêt, au 120,130.',
        ]);

        Queue::fake([\Magicoli\AssistantMcpEngine\Jobs\RunAssistantTask::class]);

        pushInWorld($avatar, $token, ['text' => 'Build me a bench.', 'id' => 'msg-1'])->assertStatus(202);
        $task = \Magicoli\AssistantMcpEngine\Models\AssistantTask::sole();
        expect(collect(pushedLines())->pluck('reply')->all())->toBe(['Je lance la construction du banc, je te dis quand il est prêt.'])
            ->and(collect(pushedLines())->first()['subtask'] ?? null)->toBeTrue();

        // The task runs on its worker, and its end makes the avatar answer, with no new message from the person.
        (new \Magicoli\AssistantMcpEngine\Jobs\RunAssistantTask($task))->handle();
        $task->refresh();
        expect($task->status)->toBe(\Magicoli\AssistantMcpEngine\Models\AssistantTask::DONE)
            ->and($task->answersByItself())->toBeTrue()
            ->and(collect(pushedLines())->where('type', 'reply')->pluck('reply')->all())
            ->toBe(['Je lance la construction du banc, je te dis quand il est prêt.', 'Ton banc est prêt, au 120,130.'])
            ->and(collect(pushedLines())->last()['messages'])->toBe(["task-{$task->id}"])
            ->and(collect(pushedLines())->last())->not->toHaveKey('subtask');
        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, 'Its report:')
            && str_contains($prompt->prompt, 'Bench built at 120,130'));
        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === 'A bench of 2 m at 120,130.'
            && str_contains((string) $prompt->agent->instructions(), 'your report reaches them by itself'));
        // In the language of the request, whatever the owner's: the task and the reply that ends it.
        expect($task->requester['words'])->toBe('Build me a bench.');
        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === 'A bench of 2 m at 120,130.'
            && str_contains((string) $prompt->agent->instructions(), 'in the language of their request: «Build me a bench.»'));
        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, 'Its report:')
            && str_contains($prompt->prompt, 'Answer in the language of their request («Build me a bench.»)'));
    });
});

describe('the language', function () {
    test('an in-world reply speaks the message\'s language, the owner\'s only when it shows none', function () {
        [$avatar, $token] = pushAvatar();
        $avatar->assistant->owner->update(['locale' => 'fr']);
        PersonalAssistant::fake(['Hi!']);

        pushInWorld($avatar, $token, ['text' => 'Hello, can you hear me?'])->assertStatus(202);

        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains((string) $prompt->agent->instructions(),
            'in the language of the message you answer, even when the conversation before it was in another one; in French only when that message shows none'));
    });
});

describe('the rule for announcements', function () {
    test('the avatar works silently and announces only a job handed to a background task', function () {
        expect(config('prompts.in_world_announce.text'))->toBe(config('prompts.in_world_announce.tool'))
            ->toContain('Never announce what you are about to do')->toContain('start_task')
            ->not->toContain('comment on the way');
    });
});

describe('memory', function () {
    test('a step keeps no copy of the request it sent', function () {
        $raw = new \Illuminate\Http\Client\Response(new \GuzzleHttp\Psr7\Response(200, [], '{}'));
        $raw->transferStats = new \GuzzleHttp\TransferStats(new \GuzzleHttp\Psr7\Request('POST', 'https://api.example/v1', [], str_repeat('x', 1_000_000)));
        $step = (new \Laravel\Ai\Gateway\StepResponse('Ok.', [], \Laravel\Ai\Responses\Data\FinishReason::Stop,
            new \Laravel\Ai\Responses\Data\TextUsage, new \Laravel\Ai\Responses\Data\Meta))->withRawResponse($raw);

        event(new \Laravel\Ai\Events\StepCompleted('inv', 1, Mockery::mock(\Laravel\Ai\Contracts\Agent::class),
            Mockery::mock(\Laravel\Ai\Contracts\Providers\TextProvider::class), 'model', true, $step, 0.1));

        expect($raw->transferStats)->toBeNull()->and($raw->body())->toBe('{}');
    });

    test('a turn grown too big stops cleanly, says so as the system, and the next one goes on', function () {
        [$avatar, $token] = pushAvatar();
        config(['assistant-mcp-engine.in_world.queued.memory_mb' => 1]);
        stepsAnthropic($avatar->assistant, [['', 'get_status'], ['Fini.']]);

        pushInWorld($avatar, $token)->assertStatus(202);

        expect(collect(pushedLines())->last())->toMatchArray(['type' => 'reply', 'status' => 'failed', 'system' => true, 'reply' => __('avatars.in_world.too_big')])
            ->and(AssistantAvatarConversation::sole()->pending)->toBe(["[im] Gudule Lapointe (11111111-2222-3333-4444-555555555555, owner):\nBuild the path."]);
    });

    test('a visitor whose turn grew too big hears a neutral line, never why', function () {
        [$avatar, $token] = pushAvatar();
        config(['assistant-mcp-engine.in_world.queued.memory_mb' => 1]);
        stepsAnthropic($avatar->assistant, [['', 'get_status'], ['Fini.']]);

        pushInWorld($avatar, $token, ['conversation' => 'local', 'channel' => 'local', 'sender' => ['name' => 'Bob Visitor', 'id' => '99999999-2222-3333-4444-555555555555', 'handler' => false]])->assertStatus(202);

        expect(collect(pushedLines())->last())->toMatchArray(['status' => 'failed', 'system' => true, 'reply' => __('avatars.in_world.too_big_visitor')]);
    });

    test('a background task grown too big ends as failed, with a plain reason', function () {
        [$avatar] = pushAvatar();
        $glm = \Magicoli\AssistantMcpEngine\Models\AssistantAiModelOption::firstOrCreate(['provider' => 'hetzner', 'model' => 'zai-org/GLM-5.3-Flash'])->id;
        $avatar->assistant->update(['options' => ['ai' => ['models' => [modelRow('conversation', $glm), modelRow('task', $glm)]]]]);
        config(['assistant-mcp-engine.tasks.memory_mb' => 1, 'ai.providers.hetzner.url' => 'https://inference.example/v1']);
        Http::fake(['https://inference.example/*' => Http::response(['choices' => []])]);
        $task = $avatar->assistant->tasks()->create(['assistant_avatar_id' => $avatar->id, 'brief' => 'Build.', 'status' => \Magicoli\AssistantMcpEngine\Models\AssistantTask::QUEUED, 'requester' => ['name' => 'Gudule Lapointe', 'channel' => 'chat']]);

        (new \Magicoli\AssistantMcpEngine\Jobs\RunAssistantTask($task))->handle();

        expect($task->refresh()->status)->toBe(\Magicoli\AssistantMcpEngine\Models\AssistantTask::FAILED)
            ->and($task->report)->toStartWith('Stopped: the job grew too heavy');
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'inference.example'));
    });
});

describe('workers', function () {
    test('an avatar never runs more turns at once than its share; the next waits, then goes', function () {
        [$avatar, $token] = pushAvatar();
        config(['assistant-mcp-engine.in_world.queued.per_avatar' => 1]);
        PersonalAssistant::fake(['Bonjour.', 'Bonjour encore.']);
        $local = $avatar->conversations()->create(['key' => 'local']);
        $local->claim('long-turn');

        pushInWorld($avatar, $token)->assertStatus(202);
        expect(AssistantInWorldTurn::sole()->status)->toBe(AssistantInWorldTurn::HELD);
        PersonalAssistant::assertNeverPrompted();

        // The long turn of the same avatar ends, and its job wakes the waiting message.
        $local->releaseClaim('long-turn');
        AssistantInWorldTurn::create(['assistant_avatar_conversation_id' => $local->id, 'status' => AssistantInWorldTurn::QUEUED,
            'message' => ['key' => 'local', 'channel' => 'local', 'sender_name' => 'Bob', 'text' => 'Hi.']]);
        (new RunInWorldTurn(AssistantInWorldTurn::where('assistant_avatar_conversation_id', $local->id)->value('id')))->handle(app(\Magicoli\AssistantMcpEngine\Ai\InWorld\InWorldTurn::class));

        expect(AssistantInWorldTurn::pluck('status')->unique()->all())->toBe([AssistantInWorldTurn::DONE]);
    });
});

describe('the lines of a turn', function () {
    test('a line the connector did not take is tried again later, with the ones after it, in order', function () {
        Queue::fake([DeliverInWorldOutput::class]);
        [$avatar] = pushAvatar();
        $conversation = $avatar->conversations()->create(['key' => PUSH_KEY]);
        $turn = AssistantInWorldTurn::create(['assistant_avatar_conversation_id' => $conversation->id, 'status' => AssistantInWorldTurn::RUNNING,
            'message' => ['key' => PUSH_KEY, 'channel' => 'im', 'sender_name' => 'Gudule Lapointe', 'text' => 'Build.']]);
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['http://connector.test/mcp' => Http::response('down', 503)]);

        TurnOutput::add($turn, ['type' => 'text', 'text' => 'Je commence.']);
        TurnOutput::add($turn, ['type' => 'reply', 'reply' => 'Fini.', 'status' => 'ok']);

        Queue::assertPushed(DeliverInWorldOutput::class, 1);
        expect(collect($turn->fresh()->outputs)->pluck('delivered')->all())->toBe([false, false]);

        // The connector is back.
        Http::swap(new \Illuminate\Http\Client\Factory);
        fakeConnector('http://connector.test/mcp');
        (new DeliverInWorldOutput($turn->id))->handle();

        expect(collect(pushedLines())->pluck('seq')->all())->toBe([1, 2])
            ->and(collect($turn->fresh()->outputs)->pluck('delivered')->all())->toBe([true, true]);
    });

    test('a deploy does not wait for queued turns, only for the ones within a request', function () {
        [$avatar] = pushAvatar();
        $avatar->conversations()->create(['key' => 'queued', 'in_flight' => ['prompt' => 'x', 'queued' => true, 'tools' => []]]);

        $this->artisan('assistant:running-turns')->expectsOutputToContain('in-world turns running: 0')->assertSuccessful();

        $avatar->conversations()->create(['key' => 'request', 'in_flight' => ['prompt' => 'y', 'tools' => []]]);
        $this->artisan('assistant:running-turns')->expectsOutputToContain('in-world turns running: 1')->assertFailed();
    });

    test('messages a dead worker left waiting are started again, never while a live turn holds them', function () {
        Queue::fake([RunInWorldTurn::class]);
        [$avatar] = pushAvatar();
        $dead = $avatar->conversations()->create(['key' => 'dead']);
        $live = $avatar->conversations()->create(['key' => 'live']);
        $live->claim('live-worker');
        foreach ([$dead, $live] as $conversation) {
            AssistantInWorldTurn::create(['assistant_avatar_conversation_id' => $conversation->id, 'status' => AssistantInWorldTurn::HELD,
                'message' => ['key' => $conversation->key, 'channel' => 'im', 'sender_name' => 'Gudule Lapointe', 'text' => 'Build.']]);
        }
        $this->travel(2)->minutes();
        $live->beat('live-worker');

        $this->artisan('assistant:in-world-recover')->expectsOutputToContain('started again: 1')->assertSuccessful();

        Queue::assertPushed(RunInWorldTurn::class, fn (RunInWorldTurn $job): bool => AssistantInWorldTurn::find($job->turnId)->conversation->is($dead));
    });

    test('a job at its step limit goes on by itself, and the person hears once that it does', function () {
        [$avatar, $token] = pushAvatar();
        config(['assistant-mcp-engine.in_world.queued.max_steps' => 2, 'ai.conversations.generate_title' => false]);
        stepsAnthropic($avatar->assistant, [['', 'get_status'], ['', 'get_status'], ['', 'get_status'], ['', 'get_status'], ['Le chemin est fait.']]);

        pushInWorld($avatar, $token)->assertStatus(202);

        $lines = collect(pushedLines());
        expect($lines->where('type', 'text')->pluck('text')->all())->toBe([__('avatars.in_world.still_working', locale: $avatar->assistant->owner->locale)])
            ->and($lines->last())->toMatchArray(['type' => 'reply', 'reply' => 'Le chemin est fait.', 'status' => 'ok']);
    });

    test('a turn stopped twice by its time limit says plainly that the job was too long', function () {
        [$avatar] = pushAvatar();
        $conversation = $avatar->conversations()->create(['key' => PUSH_KEY]);
        $message = ['key' => PUSH_KEY, 'channel' => 'im', 'sender_name' => 'Gudule Lapointe', 'text' => 'Build.', 'handler' => true];
        $answering = AssistantInWorldTurn::create(['assistant_avatar_conversation_id' => $conversation->id, 'message_id' => 'msg-1', 'status' => AssistantInWorldTurn::RUNNING, 'message' => $message]);
        $answering->update(['answered_by' => $answering->id]);

        (new RunInWorldTurn($answering->id))->failed(new \Illuminate\Queue\TimeoutExceededException('timed out'));

        expect(collect(pushedLines())->last())->toMatchArray(['type' => 'reply', 'status' => 'failed',
            'reply' => __('avatars.in_world.too_long', locale: $avatar->assistant->owner->locale)]);
    });

    test('a turn past its emergency stop gets the excuse for every message it answered', function () {
        [$avatar] = pushAvatar();
        $conversation = $avatar->conversations()->create(['key' => PUSH_KEY]);
        $message = ['key' => PUSH_KEY, 'channel' => 'im', 'sender_name' => 'Gudule Lapointe', 'text' => 'Build.', 'handler' => true];
        $answering = AssistantInWorldTurn::create(['assistant_avatar_conversation_id' => $conversation->id, 'message_id' => 'msg-2', 'status' => AssistantInWorldTurn::RUNNING, 'message' => $message]);
        $answering->update(['answered_by' => $answering->id]);
        AssistantInWorldTurn::create(['assistant_avatar_conversation_id' => $conversation->id, 'message_id' => 'msg-1', 'status' => AssistantInWorldTurn::RUNNING, 'message' => $message, 'answered_by' => $answering->id]);

        (new RunInWorldTurn($answering->id))->failed(new RuntimeException('timed out'));

        expect(collect(pushedLines())->last())->toMatchArray(['type' => 'reply', 'status' => 'failed', 'reply' => __('avatars.in_world.failed')])
            ->and(collect(pushedLines())->last()['messages'])->toEqualCanonicalizing(['msg-1', 'msg-2'])
            ->and(AssistantInWorldTurn::pluck('status')->unique()->all())->toBe([AssistantInWorldTurn::FAILED]);
    });
});
