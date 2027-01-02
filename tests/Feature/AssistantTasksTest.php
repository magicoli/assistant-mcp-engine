<?php

use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Ai\Models\ConversationMessage;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Tools\Request;
use Magicoli\AssistantMcpEngine\Ai\Agents\PersonalAssistant;
use Magicoli\AssistantMcpEngine\Ai\InWorld\InWorldMessage;
use Magicoli\AssistantMcpEngine\Ai\Tasks\CancelTask;
use Magicoli\AssistantMcpEngine\Ai\Tasks\StartTask;
use Magicoli\AssistantMcpEngine\Jobs\RunAssistantTask;
use Magicoli\AssistantMcpEngine\Models\AssistantAiModelOption;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;
use Magicoli\AssistantMcpEngine\Models\AssistantChat;
use Magicoli\AssistantMcpEngine\Models\AssistantTask;

const GUDULE = 'ec0b88d8-4f3c-43c0-bf8c-c34129f2bad8';

/** An assistant with an avatar and a background task model; returns [assistant, avatar]. */
function taskAssistant(bool $taskModel = true): array
{
    [, $assistant] = assistantWithOwner();
    $sonnet = AssistantAiModelOption::firstOrCreate(['provider' => 'anthropic', 'model' => 'claude-sonnet-5-5'])->id;
    $glm = AssistantAiModelOption::firstOrCreate(['provider' => 'hetzner', 'model' => 'zai-org/GLM-5.3-Flash'])->id;
    $assistant->update(['options' => ['ai' => ['models' => [
        modelRow('conversation', $sonnet),
        ...($taskModel ? [modelRow('task', $glm)] : []),
    ]]]]);
    $avatar = AssistantAvatar::factory()->for($assistant)->create(['connector_url' => 'http://connector.test/mcp']);
    fakeConnector('http://connector.test/mcp');

    return [$assistant, $avatar];
}

function inWorldMessage(AssistantAvatar $avatar, bool $fromHandler = true): InWorldMessage
{
    return new InWorldMessage($avatar, 'im-'.GUDULE, 'im', 'Gudule Lapointe', GUDULE, 'Build me a bench.', fromHandler: $fromHandler);
}

/** @return list<string> */
function toolNames(PersonalAssistant $agent): array
{
    return collect($agent->tools())->map(fn ($tool): string => method_exists($tool, 'name') ? $tool->name() : class_basename($tool))->all();
}

describe('starting a task', function () {
    test('the task tools come with a background task model, for the handler only', function () {
        [$assistant, $avatar] = taskAssistant();
        $owner = $assistant->owner;

        expect(toolNames(new PersonalAssistant($owner, $assistant, inWorldMessage($avatar))))->toContain('start_task', 'list_tasks', 'cancel_task')
            ->and(toolNames(new PersonalAssistant($owner, $assistant, inWorldMessage($avatar, fromHandler: false))))->not->toContain('start_task')
            ->and(toolNames((new PersonalAssistant($owner, $assistant))->forTask(new AssistantTask(['brief' => 'x']))))->toContain('wait')->not->toContain('start_task');

        [$plain, $plainAvatar] = taskAssistant(taskModel: false);
        expect(toolNames(new PersonalAssistant($plain->owner, $plain, inWorldMessage($plainAvatar))))->not->toContain('start_task');
    });

    test('a task is queued with who asked and where its report goes, one at a time', function () {
        Queue::fake();
        [$assistant, $avatar] = taskAssistant();
        $chat = AssistantChat::between($assistant->owner, $assistant);
        $tool = new StartTask($assistant, $avatar, ['name' => 'Gudule Lapointe', 'id' => GUDULE, 'channel' => 'im', 'key' => 'im-'.GUDULE], $chat);

        expect((string) $tool->handle(new Request(['brief' => 'A bench of 2 m, neo-deco, at 120,130.'])))->toContain('Task #1 started');
        $task = AssistantTask::sole();
        expect($task->status)->toBe(AssistantTask::QUEUED)
            ->and($task->requester['id'])->toBe(GUDULE)
            ->and($task->holder->is($chat))->toBeTrue();
        Queue::assertPushedOn('tasks', RunAssistantTask::class);

        expect((string) $tool->handle(new Request(['brief' => 'Another one.'])))->toContain('Not started: task #1 is still queued')
            ->and(AssistantTask::count())->toBe(1);

        return $task;
    });
});

describe('running a task', function () {
    test('the task works with its own instructions and model, then reports to its conversation', function () {
        [$assistant, $avatar] = taskAssistant();
        $chat = AssistantChat::between($assistant->owner, $assistant);
        PersonalAssistant::fake(['Earlier answer.']);
        $earlier = (new PersonalAssistant($assistant->owner, $assistant))->forParticipant($chat);
        $earlier->prompt('Hello');
        $chat->adopt($earlier->currentConversation());

        $task = $assistant->tasks()->create([
            'assistant_avatar_id' => $avatar->id, 'brief' => 'A bench of 2 m.', 'status' => AssistantTask::QUEUED,
            'requester' => ['name' => 'Gudule Lapointe', 'id' => GUDULE, 'channel' => 'im'],
            'holder_type' => $chat->getMorphClass(), 'holder_id' => $chat->id,
        ]);
        PersonalAssistant::fake(['Built: a bench at 120,130.']);

        (new RunAssistantTask($task))->handle();

        expect($task->refresh()->status)->toBe(AssistantTask::DONE)
            ->and($task->report)->toBe('Built: a bench at 120,130.');
        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === 'A bench of 2 m.'
            && str_contains((string) $prompt->agent->instructions(), '## Your background task')
            && str_contains((string) $prompt->agent->instructions(), 'send_instant_message to '.GUDULE)
            && $prompt->agent->maxSteps() === 150);
        expect(ConversationMessage::where('conversation_id', $chat->mainConversationId())->latest('id')->first()->content)
            ->toContain('Task #'.$task->id.' done')->toContain('Built: a bench');
    });

    test('a cancelled task never starts, and a failed one tells the person who asked', function () {
        [$assistant, $avatar] = taskAssistant();
        $task = $assistant->tasks()->create(['assistant_avatar_id' => $avatar->id, 'brief' => 'A bench.', 'status' => AssistantTask::QUEUED,
            'requester' => ['name' => 'Gudule Lapointe', 'id' => GUDULE, 'channel' => 'im']]);

        expect((string) (new CancelTask($assistant))->handle(new Request(['id' => $task->id])))->toContain('cancelled');
        PersonalAssistant::fake(['Should not run.']);
        (new RunAssistantTask($task->refresh()))->handle();
        PersonalAssistant::assertNeverPrompted();

        $failing = $assistant->tasks()->create(['assistant_avatar_id' => $avatar->id, 'brief' => 'A table.', 'status' => AssistantTask::QUEUED,
            'requester' => ['name' => 'Gudule Lapointe', 'id' => GUDULE, 'channel' => 'im']]);
        PersonalAssistant::fake(fn () => throw new RuntimeException('provider down'));

        (new RunAssistantTask($failing))->handle();

        expect($failing->refresh()->status)->toBe(AssistantTask::FAILED);
        Http::assertSent(fn (HttpRequest $request): bool => ($request->data()['params']['name'] ?? null) === 'send_instant_message'
            && ($request->data()['params']['arguments']['agentId'] ?? null) === GUDULE);
    });
});

describe('kinds of work', function () {
    test('without kinds, start_task asks for no kind, as before', function () {
        [$assistant, $avatar] = taskAssistant();
        $tool = new StartTask($assistant, $avatar, ['name' => 'Gudule Lapointe'], null);

        expect($tool->schema(new \Illuminate\JsonSchema\JsonSchemaTypeFactory))->not->toHaveKey('kind')
            ->and((string) $tool->description())->not->toContain('Kinds of work');
    });

    test('a kind runs on its own row, a kind without one on the Task row, and the task says which', function () {
        [$assistant, $avatar] = taskAssistant();
        $opus = AssistantAiModelOption::firstOrCreate(['provider' => 'anthropic', 'model' => 'claude-opus-5-5'])->id;
        $options = $assistant->options;
        $options['ai']['experts'] = [['name' => 'Build', 'description' => 'Building or changing objects.'], ['name' => 'Writing', 'description' => 'Articles and letters.']];
        $options['ai']['models'][] = [...modelRow('task:build', $opus), 'output_limit' => 32000];
        $assistant->update(['options' => $options]);
        Queue::fake();
        $tool = new StartTask($assistant->fresh(), $avatar, ['name' => 'Gudule Lapointe', 'id' => GUDULE, 'channel' => 'im'], null);

        expect((string) $tool->description())->toContain('- build (Build): Building or changing objects.');
        $tool->handle(new Request(['brief' => 'A bench.', 'kind' => 'build']));
        $build = AssistantTask::latest('id')->first();
        $build->update(['status' => AssistantTask::DONE]);
        $tool->handle(new Request(['brief' => 'A letter.', 'kind' => 'writing']));
        $writing = AssistantTask::latest('id')->first();

        PersonalAssistant::fake(['Built.', 'Written.']);
        $build->update(['status' => AssistantTask::QUEUED]);
        (new RunAssistantTask($build))->handle();
        (new RunAssistantTask($writing))->handle();

        expect($build->fresh()->kind)->toBe('build')->and($build->fresh()->model)->toBe('anthropic/claude-opus-5-5')
            ->and($writing->fresh()->model)->toBe('hetzner/zai-org/GLM-5.3-Flash');
        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === 'A bench.' && $prompt->agent->maxTokens() === 32000);
    });

    test('a kind\'s own instructions reach its tasks only', function () {
        [$assistant, $avatar] = taskAssistant();
        $options = $assistant->options;
        $options['ai']['experts'] = [
            ['name' => 'Build', 'description' => 'Building or changing objects.', 'instructions' => 'Script meshes with Blender, then upload them.'],
            ['name' => 'Writing', 'description' => 'Articles and letters.'],
        ];
        $assistant->update(['options' => $options]);
        $requester = ['name' => 'Gudule Lapointe', 'id' => GUDULE, 'channel' => 'im'];
        $build = $assistant->tasks()->create(['assistant_avatar_id' => $avatar->id, 'brief' => 'A bench.', 'kind' => 'build', 'status' => AssistantTask::QUEUED, 'requester' => $requester]);
        $writing = $assistant->tasks()->create(['assistant_avatar_id' => $avatar->id, 'brief' => 'A letter.', 'kind' => 'writing', 'status' => AssistantTask::QUEUED, 'requester' => $requester]);

        PersonalAssistant::fake(['Built.', 'Written.']);
        (new RunAssistantTask($build))->handle();
        (new RunAssistantTask($writing))->handle();

        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === 'A bench.'
            && str_contains((string) $prompt->agent->instructions(), 'Script meshes with Blender, then upload them.'));
        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === 'A letter.'
            && ! str_contains((string) $prompt->agent->instructions(), 'Blender'));
    });
});

test('a task\'s tool calls say which task they are for, so the connector lets it talk to the person who asked', function () {
    [$assistant, $avatar] = taskAssistant();
    config(['ai.providers.anthropic.key' => 'anthropic-key']);
    $task = $assistant->tasks()->create(['assistant_avatar_id' => $avatar->id, 'brief' => 'Walk around.', 'status' => AssistantTask::QUEUED,
        'requester' => ['name' => 'Gudule Lapointe', 'id' => GUDULE, 'channel' => 'im']]);
    stepsAnthropic($assistant, [['On y va.', 'chat'], ['Fini.']]);
    $options = $assistant->fresh()->options;
    $options['ai']['models'] = [$options['ai']['models'][0]];
    $assistant->update(['options' => $options]);

    (new RunAssistantTask($task))->handle();

    expect($task->refresh()->status)->toBe(AssistantTask::DONE);
    Http::assertSent(fn (HttpRequest $request): bool => ($request->data()['params']['name'] ?? null) === 'chat'
        && ($request->data()['params']['_meta']['pamcp/task'] ?? null) === $task->id);
});

describe('a report that comes back empty', function () {
    beforeEach(fn () => config(['ai.conversations.generate_title' => false]));

    /** A task on Sonnet only, whose answers are the given steps. */
    function taskOnSteps(array $steps): AssistantTask
    {
        [$assistant, $avatar] = taskAssistant();
        $task = $assistant->tasks()->create(['assistant_avatar_id' => $avatar->id, 'brief' => 'A bench of 2 m.', 'status' => AssistantTask::QUEUED,
            'requester' => ['name' => 'Gudule Lapointe', 'id' => GUDULE, 'channel' => 'im']]);
        stepsAnthropic($assistant, $steps);
        $options = $assistant->fresh()->options;
        $options['ai']['models'] = [$options['ai']['models'][0]];
        $assistant->update(['options' => $options]);

        return $task;
    }

    test('cut before its first word, it is asked again once, and the second answer is the report', function () {
        $task = taskOnSteps([['', null, [], 'max_tokens'], ['Built: a bench at 120,130.']]);

        (new RunAssistantTask($task))->handle();

        expect($task->refresh()->status)->toBe(AssistantTask::DONE)
            ->and($task->report)->toBe('Built: a bench at 120,130.');
    });

    test('cut while it works, it goes on with the job, not only with its report', function () {
        $task = taskOnSteps([['', 'get_status'], ['', null, [], 'max_tokens'], ['', 'get_status'], ['Built: a bench at 120,130.']]);

        (new RunAssistantTask($task))->handle();

        expect($task->refresh()->report)->toBe('Built: a bench at 120,130.');
        Http::assertSent(fn (HttpRequest $request): bool => $request->url() === 'https://api.anthropic.com/v1/messages'
            && str_contains(json_encode($request->data()['messages']), 'Go on with the work from where you stopped')
            && str_contains(json_encode($request->data()['messages']), 'your report'));
    });

    test('cut twice, the report says so plainly, never « no report »', function () {
        $task = taskOnSteps([['', null, [], 'max_tokens'], ['', null, [], 'max_tokens']]);

        (new RunAssistantTask($task))->handle();

        expect($task->refresh()->status)->toBe(AssistantTask::DONE)
            ->and($task->report)->toContain('cut off')
            ->and($task->report)->not->toContain('no report');
    });
});
