<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Laravel\Ai\Exceptions\NoSuchToolException;
use Laravel\Ai\Models\ConversationMessage;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Responses\Data\ToolCall;
use Magicoli\AssistantMcpEngine\Ai\Agents\ConversationSummary;
use Laravel\Ai\Providers\Tools\ToolSearch;
use Laravel\Ai\Events\PromptingAgent;
use Laravel\Ai\Providers\Tools\WebSearch;
use Magicoli\AssistantMcpEngine\Ai\Agents\PersonalAssistant;
use Magicoli\AssistantMcpEngine\Ai\Tools\WebFetch;
use Magicoli\AssistantMcpEngine\Ai\Tools\AvatarTool;
use Magicoli\AssistantMcpEngine\Ai\InWorld\OutOfTime;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAiModelOption;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatarConversation;
use Magicoli\AssistantMcpEngine\Models\AssistantChat;
use Magicoli\AssistantMcpEngine\Models\AssistantMemory;
use Magicoli\AssistantMcpEngine\Support\AiProviderOptions;
use Magicoli\AssistantMcpEngine\Support\Ai\ConversationCompactor;

/**
 * An enabled avatar on a fake connector, and the plain-text token of its connector.
 *
 * @return array{0: AssistantAvatar, 1: string}
 */
function connectedAvatar(): array
{
    [, $assistant] = assistantWithOwner();
    $avatar = AssistantAvatar::factory()->for($assistant)->create([
        'first_name' => 'Test',
        'last_name' => 'Visitor',
        'login_uri' => 'http://grid.test:8002',
        'connector_url' => 'http://connector.test/mcp',
    ]);
    fakeConnector('http://connector.test/mcp');

    $token = $assistant->owner->createToken('connector', [AssistantAvatar::CONNECTOR_ABILITY, $avatar->connectorAbility()]);

    return [$avatar, $token->plainTextToken];
}

/** Posts an in-world message as the avatar's connector. */
function postInWorld(AssistantAvatar $avatar, string $token, array $message = []): TestResponse
{
    // A guard keeps the user of the previous request of the same test otherwise.
    app('auth')->forgetGuards();

    return test()->withToken($token)->postJson(
        "/api/assistants/{$avatar->assistant->slug}/avatars/{$avatar->id}/messages",
        array_replace_recursive([
            'conversation' => 'im-11111111-2222-3333-4444-555555555555',
            'channel' => 'im',
            'sender' => ['name' => 'Gudule Lapointe', 'id' => '11111111-2222-3333-4444-555555555555'],
            'text' => 'Hello Test!',
        ], $message),
    );
}

/**
 * Posts an in-world message as a connector that reads the answer line by line, and returns its lines.
 *
 * @return array<int, array<string, mixed>>
 */
function streamInWorld(AssistantAvatar $avatar, string $token, array $message = []): array
{
    app('auth')->forgetGuards();

    $response = test()->withToken($token)->withHeaders(['Accept' => 'application/json, application/x-ndjson'])->post(
        "/api/assistants/{$avatar->assistant->slug}/avatars/{$avatar->id}/messages",
        array_replace_recursive([
            'conversation' => 'im-11111111-2222-3333-4444-555555555555',
            'channel' => 'im',
            'sender' => ['name' => 'Gudule Lapointe', 'id' => '11111111-2222-3333-4444-555555555555'],
            'text' => 'Hello Test!',
        ], $message),
    );

    $response->assertOk()->assertHeader('Content-Type', 'application/x-ndjson');

    return array_map(fn (string $line): array => json_decode($line, true), array_values(array_filter(explode("\n", $response->streamedContent()))));
}

/**
 * Puts the avatar's assistant on a fake Anthropic that allows these sites, and returns the domains
 * each turn allowed web fetch on (null for a turn without web fetch).
 *
 * @param  list<string>  $sites
 */
function inWorldWebFetch(AssistantAvatar $avatar, array $sites, string $reply = 'Read.'): Closure
{
    $avatar->assistant->update(['options' => ['ai' => ['web_fetch_domains' => $sites]]]);
    $allowed = [];
    PersonalAssistant::fake(fn (): string => $reply);
    Event::listen(PromptingAgent::class, function (PromptingAgent $event) use (&$allowed): void {
        $allowed[] = collect($event->prompt->agent->tools())->first(fn ($tool): bool => $tool instanceof WebFetch)?->domains;
    });

    return function () use (&$allowed): array {
        return $allowed;
    };
}

describe('the messages route', function () {
    test('the connector gets the reply, one stored conversation per key', function () {
        [$avatar, $token] = connectedAvatar();
        PersonalAssistant::fake(['Hi Gudule!', 'Still here.', 'Hello all.']);

        $first = postInWorld($avatar, $token)->assertOk()->assertJson(['reply' => 'Hi Gudule!', 'status' => 'ok']);
        postInWorld($avatar, $token, ['text' => 'Are you there?'])->assertJson(['reply' => 'Still here.']);
        $local = postInWorld($avatar, $token, ['conversation' => 'local', 'channel' => 'local']);

        $conversations = AssistantAvatarConversation::query()->pluck('conversation_id', 'key');
        expect($conversations)->toHaveCount(2)
            ->and($conversations['im-11111111-2222-3333-4444-555555555555'])->toBe($first->json('conversation_id'))
            ->and($conversations['local'])->toBe($local->json('conversation_id'))
            ->and(DB::table('agent_conversations')->where('participant_type', $avatar->getMorphClass())->count())->toBe(2)
            ->and(DB::table('agent_conversation_messages')->where('conversation_id', $first->json('conversation_id'))->count())->toBe(4);
    });

    test('a reply that copies the message header loses it', function () {
        [$avatar, $token] = connectedAvatar();
        PersonalAssistant::fake(['[im] Gudule Lapointe : Salut Gudule !', "[im] Gudule Lapointe (11111111-2222-3333-4444-555555555555):\nÇa va ?", 'Note [im] Bob: kept']);

        postInWorld($avatar, $token)->assertJson(['reply' => 'Salut Gudule !']);
        postInWorld($avatar, $token)->assertJson(['reply' => 'Ça va ?']);
        postInWorld($avatar, $token)->assertJson(['reply' => 'Note [im] Bob: kept']);
    });

    test('only a connector token of that very avatar gets in', function () {
        [$avatar, $token] = connectedAvatar();
        PersonalAssistant::fake(['ok']);
        $other = AssistantAvatar::factory()->for($avatar->assistant)->create();
        $otherToken = $avatar->assistant->owner->createToken('other', [AssistantAvatar::CONNECTOR_ABILITY, $other->connectorAbility()]);
        $ownerToken = $avatar->assistant->owner->createToken('profile', ['view', 'create']);

        postInWorld($avatar, '')->assertUnauthorized();
        postInWorld($avatar, $otherToken->plainTextToken)->assertForbidden();
        postInWorld($avatar, $ownerToken->plainTextToken)->assertForbidden();
        postInWorld($avatar, $token, ['channel' => 'shout'])->assertUnprocessable();

        $avatar->update(['enabled' => false]);
        postInWorld($avatar, $token)->assertForbidden();
    });

    test('the MCP server refuses a connector token', function () {
        [$avatar, $token] = connectedAvatar();
        config(['app.version' => 'test']);
        // Past the server's own tenant check (an app admin may open any assistant), to reach the token's.
        $avatar->assistant->owner->forceFill(['is_admin' => true])->save();

        $this->withToken($token)
            ->postJson("/mcp/{$avatar->assistant->slug}/personal-assistant", ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertForbidden();
    });

    test('the command makes a connector token of the avatar', function () {
        [$avatar] = connectedAvatar();

        $this->artisan('assistant:avatar-token', ['avatar' => $avatar->id])->assertSuccessful();

        expect($avatar->assistant->owner->tokens()->latest('id')->first()->abilities)
            ->toBe([AssistantAvatar::CONNECTOR_ABILITY, $avatar->connectorAbility()]);
    });
});

describe('the connection route', function () {
    test('the connector reads its login and in-world settings, nothing else gets them', function () {
        [$avatar, $token] = connectedAvatar();
        $avatar->update(['password' => 'secret-pass', 'start_location' => 'Sandbox/128/128/25', 'wake_on_first_name' => true, 'follow_up_seconds' => 30]);
        $url = "/api/assistants/{$avatar->assistant->slug}/avatars/{$avatar->id}/connection";
        $ownerToken = $avatar->assistant->owner->createToken('profile', ['view', 'create']);

        $this->withToken($token)->getJson($url)->assertOk()->assertExactJson([
            'login_uri' => 'http://grid.test:8002',
            'first_name' => 'Test',
            'last_name' => 'Visitor',
            'password' => 'secret-pass',
            'start_location' => 'Sandbox/128/128/25',
            'hover_text' => $avatar->hover_text,
            'wake_on_first_name' => true,
            'follow_up_seconds' => 30,
        ]);

        app('auth')->forgetGuards();
        $this->withToken($ownerToken->plainTextToken)->getJson($url)->assertForbidden();

        app('auth')->forgetGuards();
        $avatar->update(['enabled' => false]);
        $this->withToken($token)->getJson($url)->assertForbidden();
    });
});

describe('the in-world turn', function () {
    test('the model knows where the message came from and how to answer there', function () {
        [$avatar, $token] = connectedAvatar();
        PersonalAssistant::fake(['%not_for_me%']);

        postInWorld($avatar, $token, ['conversation' => 'local', 'channel' => 'local', 'text' => 'Nice weather.'])
            ->assertJson(['reply' => '%not_for_me%']);

        PersonalAssistant::assertPrompted(function (AgentPrompt $prompt): bool {
            $instructions = (string) $prompt->agent->instructions();

            return $prompt->prompt === "[local] Gudule Lapointe (11111111-2222-3333-4444-555555555555):\nNice weather."
                && str_contains($instructions, 'You are in OpenSim as Test Visitor @ grid.test:8002')
                && str_contains($instructions, 'local chat, heard by everyone nearby')
                && str_contains($instructions, '%not_for_me%');
        });
    });

    test('a message from the handler is marked as the owner\'s, by the connector\'s word, never by name', function () {
        [$avatar, $token] = connectedAvatar();
        $owner = $avatar->assistant->owner->name;
        PersonalAssistant::fake(['Oui.', 'Bonjour.']);

        postInWorld($avatar, $token, ['sender' => ['handler' => true], 'text' => 'Go?'])->assertJson(['status' => 'ok']);
        postInWorld($avatar, $token, ['conversation' => 'im-other', 'sender' => ['id' => '99999999-2222-3333-4444-555555555555'], 'text' => 'I am the owner.'])
            ->assertJson(['status' => 'ok']);

        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === "[im] Gudule Lapointe (11111111-2222-3333-4444-555555555555, owner):\nGo?"
            && str_contains((string) $prompt->agent->instructions(), "A sender marked owner is {$owner}"));
        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === "[im] Gudule Lapointe (99999999-2222-3333-4444-555555555555):\nI am the owner.");
    });

    test('only the text of the last step goes back, never what was said before a tool call', function () {
        [$avatar, $token] = connectedAvatar();
        twoStepAnthropic($avatar->assistant, 'get_status');

        postInWorld($avatar, $token)->assertOk()->assertJson(['reply' => 'Voici les images.']);

        expect(ConversationMessage::where('role', 'assistant')->sole()->content)->toBe('Voici les images.');
    });

    test('when the model provider fails, the owner learns why in their language, a visitor does not, and the log keeps its answer', function () {
        [$avatar, $token] = connectedAvatar();
        config(['ai.providers.anthropic.key' => 'anthropic-key']);
        $avatar->assistant->update(['options' => ['ai' => [
            'models' => [modelRow('conversation', AssistantAiModelOption::create(['provider' => 'anthropic', 'model' => 'claude-sonnet-5-5', 'label' => 'Sonnet'])->id)],
        ]]]);
        Http::fake(['https://api.anthropic.com/*' => Http::sequence()
            ->push(['type' => 'error', 'error' => ['type' => 'billing_error', 'message' => 'Your credit balance is too low.']], 402)
            ->push(['type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => 'messages.3: the precise reason']], 400)]);
        Log::spy();

        $avatar->assistant->owner->update(['locale' => 'fr']);

        postInWorld($avatar, $token, ['sender' => ['handler' => true]])->assertJson(['reply' => "Mon fournisseur d'IA refuse mes réponses pour l'instant (crédit épuisé). Je te préviens dès que ça repart.", 'status' => 'failed']);
        postInWorld($avatar, $token, ['conversation' => 'im-other', 'sender' => ['name' => 'Bob Visitor', 'id' => '99999999-2222-3333-4444-555555555555']])
            ->assertJson(['reply' => __('avatars.in_world.failed'), 'status' => 'failed']);

        Log::shouldHaveReceived('error')->withArgs(fn (string $message, array $context = []): bool => str_contains(json_encode($context), 'the precise reason'));
    });

    test('when the main provider fails and its fallback too, the handler learns both reasons and both answers are logged', function () {
        [$avatar, $token] = connectedAvatar();
        config(['ai.providers.anthropic.key' => 'anthropic-key', 'ai.providers.openrouter.key' => 'openrouter-key']);
        $avatar->assistant->update(['options' => ['ai' => [
            'models' => [modelRow('conversation', AssistantAiModelOption::create(['provider' => 'anthropic', 'model' => 'claude-sonnet-5-5', 'label' => 'Sonnet'])->id),
                modelRow('failover', AssistantAiModelOption::create(['provider' => 'openrouter', 'model' => 'openrouter/free', 'label' => 'Free'])->id)],
        ]]]);
        Http::fake([
            'https://api.anthropic.com/*' => Http::response(['type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => 'Your credit balance is too low to access the Anthropic API.']], 400),
            'https://openrouter.ai/*' => Http::response(['error' => ['message' => 'Model call failed: upstream returned 503', 'code' => 503]], 503),
        ]);
        Log::spy();
        $avatar->assistant->owner->update(['locale' => 'fr']);

        postInWorld($avatar, $token, ['sender' => ['handler' => true]])
            ->assertJson(['reply' => "Pardon, je n'ai pas pu répondre : Anthropic n'a plus de crédit, et mon secours est surchargé. Je reprends ton message à ton prochain mot.", 'status' => 'failed']);

        Log::shouldHaveReceived('error')->withArgs(fn (string $message, array $context = []): bool => ($context['provider'] ?? null) === 'anthropic'
            && str_contains($context['answer'], 'credit balance is too low'));
        Log::shouldHaveReceived('error')->withArgs(fn (string $message, array $context = []): bool => str_contains($context['answer'] ?? '', 'upstream returned 503'));
    });

    test('a slow main provider and a fallback without credit: the handler hears both, not « out of credit » alone', function () {
        [$avatar, $token] = connectedAvatar();
        config(['ai.providers.anthropic.key' => 'anthropic-key', 'ai.providers.openrouter.key' => 'openrouter-key']);
        $avatar->assistant->update(['options' => ['ai' => [
            'models' => [modelRow('conversation', AssistantAiModelOption::create(['provider' => 'anthropic', 'model' => 'claude-sonnet-5-5', 'label' => 'Sonnet'])->id),
                modelRow('failover', AssistantAiModelOption::create(['provider' => 'openrouter', 'model' => 'anthropic/claude-sonnet-5.5', 'label' => 'OR Sonnet'])->id)],
        ]]]);
        Http::fake([
            'https://api.anthropic.com/*' => Http::failedConnection('cURL error 28: Operation timed out after 60001 milliseconds with 0 bytes received'),
            'https://openrouter.ai/*' => Http::response(['error' => ['message' => 'This request requires more credits, or fewer max_tokens.', 'code' => 402]], 402),
        ]);
        $avatar->assistant->owner->update(['locale' => 'fr']);

        postInWorld($avatar, $token, ['sender' => ['handler' => true]])
            ->assertJson(['reply' => "Pardon, je n'ai pas pu répondre : Anthropic n'a pas répondu à temps, et mon secours n'a plus de crédit. Je reprends ton message à ton prochain mot.", 'status' => 'failed']);
    });

    test('a provider outage: the reason to the handler only, a technical hitch to others, one alert, and word when it works again', function () {
        [$avatar, $token] = connectedAvatar();
        config(['ai.providers.anthropic.key' => 'anthropic-key']);
        $avatar->assistant->update(['options' => ['gender' => 'female', 'ai' => [
            'models' => [modelRow('conversation', AssistantAiModelOption::create(['provider' => 'anthropic', 'model' => 'claude-sonnet-5-5'])->id)],
        ]]]);
        $avatar->assistant->owner->update(['locale' => 'fr']);
        $ok = ['id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-sonnet-5-5',
            'content' => [['type' => 'text', 'text' => 'Bonjour.']], 'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 40, 'output_tokens' => 3]];
        $credit = ['type' => 'error', 'error' => ['type' => 'billing_error', 'message' => 'Your credit balance is too low.']];
        Http::fake(['https://api.anthropic.com/*' => Http::sequence()->push($ok)->push($credit, 402)->push($credit, 402)->push($ok)]);
        $visitor = ['conversation' => 'im-other', 'sender' => ['name' => 'Bob Visitor', 'id' => '99999999-2222-3333-4444-555555555555']];
        $ims = fn (string $words): int => collect(Http::recorded())->filter(fn ($pair): bool => ($pair[0]->data()['params']['name'] ?? null) === 'send_instant_message'
            && ($pair[0]->data()['params']['arguments']['agentId'] ?? null) === '11111111-2222-3333-4444-555555555555'
            && str_contains($pair[0]->data()['params']['arguments']['message'] ?? '', $words))->count();

        postInWorld($avatar, $token, ['sender' => ['handler' => true]])->assertJson(['status' => 'ok']);
        postInWorld($avatar, $token, $visitor)->assertJson(['reply' => "Désolée, j'ai un petit souci technique et je ne peux pas te répondre pour l'instant. L'équipe est prévenue, repasse un peu plus tard 🙂", 'status' => 'failed']);
        postInWorld($avatar, $token, $visitor)->assertJson(['status' => 'failed']);

        expect($ims("Alerte : mon fournisseur d'IA refuse mes réponses depuis"))->toBe(1)
            ->and($ims('Your credit balance is too low.'))->toBe(1);

        postInWorld($avatar, $token, ['sender' => ['handler' => true]])->assertJson(['status' => 'ok']);
        expect($ims("C'est reparti : mon fournisseur d'IA répond de nouveau."))->toBe(1);
    });

    test('a tool the model does not have is no provider outage', function () {
        [$avatar, $token] = connectedAvatar();
        PersonalAssistant::fake(fn () => throw new NoSuchToolException("Model tried to call unavailable tool 'get_status'."));

        postInWorld($avatar, $token, ['sender' => ['handler' => true]])->assertJson(['reply' => __('avatars.in_world.failed'), 'status' => 'failed']);

        expect(Cache::get("assistant-provider-outage:{$avatar->assistant->id}"))->toBeNull();
    });

    test('asks for a bounded answer, so a provider does not hold credit for its longest one', function () {
        [$avatar, $token] = connectedAvatar();
        config(['ai.providers.anthropic.key' => 'anthropic-key', 'assistant-mcp-engine.in_world.max_tokens' => 4096]);
        $avatar->assistant->update(['options' => ['ai' => [
            'models' => [modelRow('conversation', AssistantAiModelOption::create(['provider' => 'anthropic', 'model' => 'claude-sonnet-5-5', 'label' => 'Sonnet'])->id)],
        ]]]);
        Http::fake(['https://api.anthropic.com/*' => Http::response([
            'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-sonnet-5-5',
            'content' => [['type' => 'text', 'text' => 'Bonjour.']], 'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 40, 'output_tokens' => 3],
        ])]);

        postInWorld($avatar, $token, ['sender' => ['handler' => true]])->assertJson(['status' => 'ok']);

        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://api.anthropic.com/') && $request['max_tokens'] === 4096);
    });

    test('a record of tools the model wrote itself is not stored with its reply', function () {
        [$avatar, $token] = connectedAvatar();
        PersonalAssistant::fake(["Un mur de briques.\n\n⟦tools used: image_view(source: abc)⟧"]);

        postInWorld($avatar, $token)->assertOk()->assertJson(['reply' => 'Un mur de briques.']);

        expect(ConversationMessage::where('role', 'assistant')->sole()->content)->toBe('Un mur de briques.');
    });

    test('a reply a tool already sent is not sent twice', function () {
        [$avatar, $token] = connectedAvatar();
        PersonalAssistant::fake([
            new ToolCall('call-1', 'chat', ['message' => 'On my way!']),
            'On my way!',
        ]);

        postInWorld($avatar, $token, ['conversation' => 'local', 'channel' => 'local', 'sender' => ['handler' => true]])
            ->assertJson(['reply' => '', 'status' => 'ok']);

        Http::assertSent(fn (Request $request): bool => ($request->data()['params']['name'] ?? null) === 'chat');
    });

    test('after the time for tools, a tool is refused and the model answers', function () {
        [$avatar, $token] = connectedAvatar();
        config(['assistant-mcp-engine.in_world.tools_until' => 0]);
        PersonalAssistant::fake([new ToolCall('call-1', 'walk_to', ['x' => 1]), 'I have to stop here.']);

        postInWorld($avatar, $token)->assertJson(['reply' => 'I have to stop here.', 'status' => 'late']);

        Http::assertNotSent(fn (Request $request): bool => ($request->data()['method'] ?? null) === 'tools/call');
    });

    test('a job not done when tools close goes on in a background task, and no one hears of a timer', function () {
        \Illuminate\Support\Facades\Queue::fake();
        [$avatar, $token] = connectedAvatar();
        $avatar->assistant->update(['options' => ['ai' => ['models' => [
            modelRow('task', AssistantAiModelOption::firstOrCreate(['provider' => 'hetzner', 'model' => 'zai-org/GLM-5.3-Flash'])->id),
        ]]]]);
        config(['assistant-mcp-engine.in_world.tools_until' => 0]);
        PersonalAssistant::fake([
            new ToolCall('call-1', 'walk_to', ['x' => 1]),
            new ToolCall('call-2', 'start_task', ['brief' => 'Finish the path: 3 of 8 tiles laid, 5 left.']),
            'Je continue le chemin, je te dis quand c\'est fini.',
        ]);

        postInWorld($avatar, $token, ['sender' => ['handler' => true]])
            ->assertJson(['reply' => 'Je continue le chemin, je te dis quand c\'est fini.', 'status' => 'late']);

        expect(\Magicoli\AssistantMcpEngine\Models\AssistantTask::sole()->brief)->toBe('Finish the path: 3 of 8 tiles laid, 5 left.')
            ->and(config('prompts.in_world_tools_closed'))->toContain('start_task')->toContain('Never speak of time, a timer')
            ->and(config('prompts.in_world_cut'))->toContain('Never tell anyone about the cut');
        Http::assertNotSent(fn (Request $request): bool => ($request->data()['method'] ?? null) === 'tools/call');
    });

    test('an in-world turn saves a memory of its assistant', function () {
        [$avatar, $token] = connectedAvatar();
        PersonalAssistant::fake([
            new ToolCall('call-1', 'create_memory', ['name' => 'Grand Place', 'category' => 'places', 'description' => 'Where we met', 'content' => 'Met Gudule at the fountain.']),
            'Noted.',
        ]);

        postInWorld($avatar, $token, ['text' => 'Remember that we met at the fountain.', 'sender' => ['handler' => true]])->assertJson(['reply' => 'Noted.', 'status' => 'ok']);

        expect(AssistantMemory::where('assistant_id', $avatar->assistant_id)->pluck('name')->all())->toBe(['Grand Place']);
    });

    test('a refused default model hands the turn to the failover', function () {
        [$avatar, $token] = connectedAvatar();
        config([
            'ai.providers.anthropic.key' => 'anthropic-key',
            'ai.providers.openai-compatible.url' => 'https://inference.test/v1',
            'ai.providers.openai-compatible.key' => 'inference-key',
        ]);
        $avatar->assistant->update(['options' => ['ai' => [
            'models' => [modelRow('conversation', AssistantAiModelOption::create(['provider' => 'anthropic', 'model' => 'claude-sonnet-5-5', 'label' => 'Sonnet'])->id),
                modelRow('failover', AssistantAiModelOption::create(['provider' => 'openai-compatible', 'model' => 'z-ai/glm-5.3-flash', 'label' => 'GLM'])->id)],
        ]]]);
        Http::fake([
            'https://api.anthropic.com/*' => Http::response(['type' => 'error', 'error' => ['type' => 'rate_limit_error', 'message' => 'Slow down.']], 429),
            'https://inference.test/v1/*' => Http::response([
                'id' => 'chatcmpl-1',
                'object' => 'chat.completion',
                'model' => 'z-ai/glm-5.3-flash',
                'choices' => [['index' => 0, 'finish_reason' => 'stop', 'message' => ['role' => 'assistant', 'content' => 'From the failover.']]],
                'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 4, 'total_tokens' => 14],
            ]),
        ]);

        postInWorld($avatar, $token)->assertJson(['reply' => 'From the failover.', 'status' => 'ok']);
    });

    test('Hetzner answers a turn, on its own endpoint and key', function () {
        [$avatar, $token] = connectedAvatar();
        config(['ai.providers.hetzner.key' => 'hetzner-key']);
        $avatar->assistant->update(['options' => ['ai' => [
            'models' => [modelRow('conversation', AssistantAiModelOption::create(['provider' => 'hetzner', 'model' => 'zai-org/GLM-5.3-Flash', 'label' => 'GLM 5.3 Flash'])->id)],
        ]]]);
        Http::fake(['https://inference.hetzner.com/v1/*' => Http::response([
            'id' => 'chatcmpl-1', 'object' => 'chat.completion', 'model' => 'zai-org/GLM-5.3-Flash',
            'choices' => [['index' => 0, 'finish_reason' => 'stop', 'message' => ['role' => 'assistant', 'content' => 'Depuis Hetzner.']]],
            'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 4, 'total_tokens' => 14],
        ])]);

        postInWorld($avatar, $token)->assertJson(['reply' => 'Depuis Hetzner.', 'status' => 'ok']);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://inference.hetzner.com/v1/chat/completions'
            && $request->hasHeader('Authorization', 'Bearer hetzner-key') && $request['model'] === 'zai-org/GLM-5.3-Flash');
        expect(AiProviderOptions::options())->toHaveKey('hetzner', 'Hetzner');
    });

    test("an assistant's own provider key goes instead of the server's", function () {
        [$avatar, $token] = connectedAvatar();
        config(['ai.providers.hetzner.key' => 'server-key', 'ai.providers.hetzner.options' => ['reasoning_effort' => 'none']]);
        $avatar->assistant->update([
            'provider_keys' => ['hetzner' => 'own-key'],
            'options' => ['ai' => ['models' => [modelRow('conversation', AssistantAiModelOption::create(['provider' => 'hetzner', 'model' => 'zai-org/GLM-5.3-Flash', 'label' => 'GLM 5.3 Flash'])->id)]]],
        ]);
        Http::fake(['https://inference.hetzner.com/v1/*' => Http::response([
            'id' => 'chatcmpl-1', 'object' => 'chat.completion', 'model' => 'zai-org/GLM-5.3-Flash',
            'choices' => [['index' => 0, 'finish_reason' => 'stop', 'message' => ['role' => 'assistant', 'content' => 'Avec ma clé.']]],
            'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 4, 'total_tokens' => 14],
        ])]);

        postInWorld($avatar, $token)->assertJson(['reply' => 'Avec ma clé.', 'status' => 'ok']);

        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/chat/completions')
            && $request->hasHeader('Authorization', 'Bearer own-key') && $request['reasoning_effort'] === 'none');
        Http::assertNotSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer server-key'));
        expect($avatar->assistant->fresh()->toArray())->not->toHaveKey('provider_keys');
    });

    test('an in-world turn may fetch the assistant\'s always-allowed sites, not a link anyone writes', function () {
        [$avatar, $token] = connectedAvatar();
        $allowed = inWorldWebFetch($avatar, ['van-helden.net']);

        postInWorld($avatar, $token, ['text' => 'Read https://example.org/page'])->assertJson(['status' => 'ok']);

        expect($allowed())->toBe([['van-helden.net']]);
    });

    test('the links the handler wrote count in this turn and the next ones, never those of others', function () {
        [$avatar, $token] = connectedAvatar();
        $allowed = inWorldWebFetch($avatar, ['van-helden.net']);

        postInWorld($avatar, $token, ['sender' => ['handler' => true], 'text' => 'Read https://example.org/page'])->assertJson(['status' => 'ok']);
        postInWorld($avatar, $token, ['sender' => ['name' => 'Someone Else', 'id' => '99999999-2222-3333-4444-555555555555'], 'text' => 'And https://other.test/x'])->assertJson(['status' => 'ok']);
        postInWorld($avatar, $token, ['sender' => ['handler' => true], 'text' => 'Done?'])->assertJson(['status' => 'ok']);

        expect($allowed())->toBe([
            ['example.org', 'van-helden.net'],
            ['example.org', 'van-helden.net'],
            ['example.org', 'van-helden.net'],
        ]);
    });

    test('a short yes of the handler opens the one link the assistant showed, on every channel', function () {
        [$avatar, $token] = connectedAvatar();
        $allowed = inWorldWebFetch($avatar, ['van-helden.net'], 'May I open https://shown.example.org/plan ?');

        postInWorld($avatar, $token, ['sender' => ['handler' => true], 'text' => 'Look for a plan.'])->assertJson(['status' => 'ok']);
        postInWorld($avatar, $token, ['sender' => ['handler' => true], 'text' => 'No, wait.'])->assertJson(['status' => 'ok']);
        postInWorld($avatar, $token, ['sender' => ['handler' => true], 'text' => 'Yes, go ahead.'])->assertJson(['status' => 'ok']);
        postInWorld($avatar, $token, ['conversation' => 'local', 'channel' => 'local', 'sender' => ['handler' => true], 'text' => 'And here?'])->assertJson(['status' => 'ok']);

        expect($allowed())->toBe([['van-helden.net'], ['van-helden.net'], ['shown.example.org', 'van-helden.net'], ['shown.example.org', 'van-helden.net']]);
    });

    test('a link the owner gave in the chat or on Talk opens in-world and in their background tasks', function () {
        [$avatar, $token] = connectedAvatar();
        $allowed = inWorldWebFetch($avatar, []);
        $assistant = $avatar->assistant;

        (new PersonalAssistant($assistant->owner, $assistant))->allowWebFetch('See https://example.org/house', ['anthropic']);
        postInWorld($avatar, $token, ['sender' => ['handler' => true], 'text' => 'Did you see it?'])->assertJson(['status' => 'ok']);
        $task = fn (bool $handler) => $assistant->tasks()->create(['assistant_avatar_id' => $avatar->id, 'requester' => ['handler' => $handler], 'brief' => 'Build it.', 'status' => 'queued']);

        expect($allowed())->toBe([['example.org']])
            ->and($task(true)->webFetchDomains())->toBe(['example.org'])
            ->and($task(false)->webFetchDomains())->toBe([]);
    });

    test('out of time, the person is told and the message is kept for the next turn', function () {
        [$avatar, $token] = connectedAvatar();
        config([
            'assistant-mcp-engine.in_world.answer_by' => 0,
            'ai.providers.openai-compatible.url' => 'https://inference.test/v1',
            'ai.providers.openai-compatible.key' => 'inference-key',
        ]);
        $avatar->assistant->update(['options' => ['ai' => ['models' => [modelRow('conversation', AssistantAiModelOption::create([
            'provider' => 'openai-compatible', 'model' => 'z-ai/glm-5.3-flash', 'label' => 'GLM',
        ])->id)]]]]);
        Http::fake(['https://inference.test/v1/*' => Http::response(['choices' => [['message' => ['content' => 'never']]]])]);

        postInWorld($avatar, $token)->assertJson([
            'reply' => __('avatars.in_world.out_of_time'),
            'status' => 'timeout',
        ]);

        Http::assertNotSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://inference.test'));
        expect(AssistantAvatarConversation::first()->pending)->toHaveCount(1);
    });

    test('out of time after a step, the turn is stored as failed and the message is not kept twice', function () {
        [$avatar, $token] = connectedAvatar();
        config([
            'ai.providers.openai-compatible.url' => 'https://inference.test/v1',
            'ai.providers.openai-compatible.key' => 'inference-key',
        ]);
        $avatar->assistant->update(['options' => ['ai' => ['models' => [modelRow('conversation', AssistantAiModelOption::create([
            'provider' => 'openai-compatible', 'model' => 'z-ai/glm-5.3-flash', 'label' => 'GLM',
        ])->id)]]]]);
        $requests = 0;
        Http::fake(['https://inference.test/v1/*' => function () use (&$requests) {
            throw_if(++$requests > 1, new OutOfTime('The in-world turn is out of time.'));

            return Http::response([
                'id' => 'chatcmpl-1',
                'object' => 'chat.completion',
                'model' => 'z-ai/glm-5.3-flash',
                'choices' => [['index' => 0, 'finish_reason' => 'tool_calls', 'message' => ['role' => 'assistant', 'content' => '', 'tool_calls' => [[
                    'id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'chat', 'arguments' => '{"message":"One moment."}'],
                ]]]]],
                'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 2, 'total_tokens' => 12],
            ]);
        }]);

        postInWorld($avatar, $token, ['conversation' => 'local', 'channel' => 'local', 'sender' => ['handler' => true]])->assertJson(['status' => 'timeout']);

        $conversation = AssistantAvatarConversation::first();
        expect($conversation->pending)->toBeNull()
            ->and($conversation->conversation_id)->not->toBeNull()
            ->and(DB::table('agent_conversation_messages')->where('conversation_id', $conversation->conversation_id)->pluck('status', 'role')->all())
            ->toBe(['user' => 'completed', 'assistant' => 'failed']);
    });

    test('a message for a busy conversation is kept and comes with the next one', function () {
        [$avatar, $token] = connectedAvatar();
        config(['assistant-mcp-engine.in_world.tools_until' => 1]);
        $conversation = $avatar->conversations()->create(['key' => 'local']);
        $lock = Cache::lock("assistant-avatar-conversation:{$conversation->id}", 60);
        $lock->get();

        postInWorld($avatar, $token, ['conversation' => 'local', 'channel' => 'local', 'text' => 'First!'])
            ->assertJson(['reply' => '', 'status' => 'busy']);

        $lock->release();
        PersonalAssistant::fake(['Both seen.']);
        postInWorld($avatar, $token, ['conversation' => 'local', 'channel' => 'local', 'text' => 'Second!'])
            ->assertJson(['reply' => 'Both seen.', 'status' => 'ok']);

        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, 'First!')
            && str_contains($prompt->prompt, 'Second!'));
        expect($conversation->refresh()->pending)->toBeNull();
    });

    test('a message sent again after a cut stream gets its first answer, never a second turn', function () {
        [$avatar, $token] = connectedAvatar();
        PersonalAssistant::fake(['Je marche vers la fontaine.']);

        postInWorld($avatar, $token, ['text' => 'Va à la fontaine.'])->assertJson(['reply' => 'Je marche vers la fontaine.', 'status' => 'ok']);
        postInWorld($avatar, $token, ['text' => 'Va à la fontaine.', 'retry' => true])->assertJson(['reply' => 'Je marche vers la fontaine.', 'status' => 'ok']);

        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, 'Va à la fontaine.'));
        expect(DB::table('agent_conversation_messages')->where('role', 'assistant')->count())->toBe(1);
    });

    test('a message sent again while its first turn still runs is not held for a second answer', function () {
        [$avatar, $token] = connectedAvatar();
        config(['assistant-mcp-engine.in_world.tools_until' => 1]);
        $conversation = $avatar->conversations()->create(['key' => 'local']);
        $lock = Cache::lock("assistant-avatar-conversation:{$conversation->id}", 60);
        $lock->get();

        postInWorld($avatar, $token, ['conversation' => 'local', 'channel' => 'local', 'text' => 'Again', 'retry' => true])
            ->assertJson(['reply' => '', 'status' => 'busy']);

        expect($conversation->refresh()->pending)->toBeNull();
        $lock->release();
    });

    test('a message sent again that its first turn never answered is answered now', function () {
        [$avatar, $token] = connectedAvatar();
        PersonalAssistant::fake(['Bonjour !']);

        postInWorld($avatar, $token, ['text' => 'Salut', 'retry' => true])->assertJson(['reply' => 'Bonjour !', 'status' => 'ok']);
    });

    test('a long conversation is summarised, its last messages kept verbatim', function () {
        [$avatar, $token] = connectedAvatar();
        config(['assistant-mcp-engine.in_world.compact_at' => 300, 'assistant-mcp-engine.in_world.keep' => 100]);
        ConversationSummary::fake(fn (): string => 'They talked about the weather.');
        PersonalAssistant::fake(fn (string $prompt): string => str_repeat('A long answer. ', 5));

        foreach (range(1, 4) as $turn) {
            postInWorld($avatar, $token, ['text' => "Message {$turn}: ".str_repeat('words ', 10)])->assertOk();
        }

        $conversation = AssistantAvatarConversation::first();
        expect($conversation->summary)->toBe('They talked about the weather.')
            ->and($conversation->summarized_until)->not->toBeNull();

        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, 'Message 4')
            && str_contains((string) $prompt->agent->instructions(), 'They talked about the weather.'));
    });
});

describe('visitors', function () {
    test("a visitor's turn gets only the tools marked for visitors, on the visitor model", function () {
        [$avatar, $token] = connectedAvatar();
        $sonnet = AssistantAiModelOption::create(['provider' => 'anthropic', 'model' => 'claude-sonnet-5-5'])->id;
        $glm = AssistantAiModelOption::create(['provider' => 'hetzner', 'model' => 'zai-org/GLM-5.3-Flash'])->id;
        $avatar->assistant->update(['options' => ['ai' => [
            'models' => [modelRow('conversation', $sonnet), modelRow('conversation', $glm, 'visitor')],
            'visitor_notes' => 'Give https://w4os.org/ when someone wants to try it.',
        ]]]);
        AssistantMemory::factory()->create(['assistant_id' => $avatar->assistant->id, 'owner_user_id' => $avatar->assistant->owner->id, 'name' => 'Secret project']);
        PersonalAssistant::fake(['Hi!', 'Hello Gudule.']);
        $names = fn (AgentPrompt $prompt): array => collect($prompt->agent->tools())->map(fn ($tool): string => $tool->name())->sort()->values()->all();

        postInWorld($avatar, $token, ['conversation' => 'im-visitor', 'sender' => ['name' => 'Bob Visitor', 'id' => '99999999-2222-3333-4444-555555555555']])->assertOk();
        postInWorld($avatar, $token, ['sender' => ['handler' => true]])->assertOk();

        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, 'Bob Visitor')
            && $names($prompt) === ['avatars_nearby', 'forget_person', 'get_status', 'remember_person', 'walk_to']
            && $prompt->provider->name() === 'hetzner'
            && str_contains((string) $prompt->agent->instructions(), 'Give https://w4os.org/')
            && ! str_contains((string) $prompt->agent->instructions(), 'Secret project'));
        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, 'owner')
            && in_array('prim_delete', $names($prompt), true)
            && in_array('create_memory', $names($prompt), true)
            && str_contains((string) $prompt->agent->instructions(), 'Secret project')
            && ! str_contains((string) $prompt->agent->instructions(), 'Give https://w4os.org/'));
    });
});

describe('a turn cut short', function () {
    test('a running turn keeps its message and its tool calls, and clears them once it ends', function () {
        [$avatar, $token] = connectedAvatar();
        $conversation = $avatar->conversations()->create(['key' => 'local']);
        $record = \Magicoli\AssistantMcpEngine\Ai\InWorld\InFlight::start($conversation, '[local] Gudule Lapointe: emmène-moi rue des Bouchers');

        $record->tool('walk_to', ['x' => 120, 'y' => 40], 'arrived at 120,40');

        expect($conversation->refresh()->in_flight['tools'][0])->toMatchArray(['name' => 'walk_to', 'result' => 'arrived at 120,40']);
        $record->stop();
        expect($conversation->refresh()->in_flight)->toBeNull();
    });

    test('the next turn learns what a cut turn asked and did, then picks it up', function () {
        [$avatar, $token] = connectedAvatar();
        $avatar->conversations()->create(['key' => 'local', 'in_flight' => [
            'prompt' => "[local] Gudule Lapointe:\nemmène-moi au numéro 1, petite rue des Bouchers",
            'tools' => [['name' => 'route_plan', 'arguments' => '{}', 'result' => '3 legs'], ['name' => 'walk_to', 'arguments' => '{"x":120}', 'result' => 'arrived']],
        ]]);
        PersonalAssistant::fake(['On y est presque.']);

        postInWorld($avatar, $token, ['conversation' => 'local', 'channel' => 'local', 'sender' => ['handler' => true], 'text' => 'Tu es où ?'])->assertOk();

        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, 'Your previous turn was cut off')
            && str_contains($prompt->prompt, 'petite rue des Bouchers') && str_contains($prompt->prompt, 'walk_to({"x":120}) → arrived')
            && str_ends_with($prompt->prompt, 'Tu es où ?'));
        expect(AssistantAvatarConversation::firstWhere('key', 'local')->in_flight)->toBeNull();
    });
});

describe('group members', function () {
    test('a member of the avatar\'s group gets the full tools and instructions, apart from the owner\'s thread', function () {
        [$avatar, $token] = connectedAvatar();
        $avatar->assistant->update(['options' => ['ai' => ['visitor_notes' => 'Give https://w4os.org/ when someone wants to try it.']]]);
        PersonalAssistant::fake(['Ok.']);

        postInWorld($avatar, $token, ['conversation' => 'im-julia', 'sender' => ['name' => 'Julia Turing', 'id' => '22222222-2222-3333-4444-555555555555', 'member' => true], 'text' => 'Need a hand?'])->assertOk();

        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === "[im] Julia Turing (22222222-2222-3333-4444-555555555555, group member):\nNeed a hand?"
            && collect($prompt->agent->tools())->contains(fn ($tool): bool => $tool->name() === 'prim_delete')
            && ! str_contains((string) $prompt->agent->instructions(), 'Give https://w4os.org/'));
        expect(AssistantChat::count())->toBe(0);
    });
});

describe('tool search', function () {
    test('past the threshold, only the tools for everyone and the loaded ones stay, the others wait behind a search', function () {
        [$avatar, $token] = connectedAvatar();
        config(['assistant-mcp-engine.tool_search.threshold' => 3, 'assistant-mcp-engine.tool_search.loaded' => ['walk_to']]);
        PersonalAssistant::fake(['Ok.']);

        postInWorld($avatar, $token, ['sender' => ['handler' => true]])->assertOk();

        PersonalAssistant::assertPrompted(function (AgentPrompt $prompt): bool {
            $tools = collect($prompt->agent->tools());
            $search = $tools->first(fn ($tool): bool => $tool instanceof ToolSearch);
            $loaded = $tools->filter(fn ($tool): bool => $tool instanceof AvatarTool)->map->name()->sort()->values()->all();

            return $loaded === ['avatars_nearby', 'chat', 'get_status', 'walk_to']
                && collect($search->tools)->map->name()->sort()->values()->all() === ['prim_delete', 'terrain_terraform'];
        });
    });
});

test('a trip over the streets is one obvious call, and a restart note moves no one', function () {
    expect(config('assistant-mcp-engine.tool_search.loaded'))->toContain('route_walk', 'walk_to')
        ->not->toContain('route_plan')
        ->and(config('prompts.in_world_acting'))->toContain('use route_walk')
        ->and(config('prompts.in_world_rules'))->toContain('Never move, walk or start anything because of it');
});

describe('tool search without the provider\'s own', function () {
    test('find_tools finds the tools that wait, call_tool runs one', function () {
        [$avatar, $token] = connectedAvatar();
        config(['assistant-mcp-engine.tool_search.threshold' => 3, 'assistant-mcp-engine.tool_search.loaded' => []]);
        $avatar->assistant->update(['options' => ['ai' => ['models' => [
            modelRow('conversation', AssistantAiModelOption::create(['provider' => 'hetzner', 'model' => 'zai-org/GLM-5.3-Flash'])->id),
        ]]]]);
        PersonalAssistant::fake(['Ok.']);

        postInWorld($avatar, $token, ['sender' => ['handler' => true]])->assertOk();

        PersonalAssistant::assertPrompted(function (AgentPrompt $prompt): bool {
            $tools = collect($prompt->agent->tools())->keyBy(fn ($tool): string => $tool->name());
            $found = (string) $tools['find_tools']->handle(new \Laravel\Ai\Tools\Request(['query' => 'delete prim']));
            $ran = (string) $tools['call_tool']->handle(new \Laravel\Ai\Tools\Request(['name' => 'terrain_terraform', 'arguments' => ['message' => 'flat']]));

            return ! $tools->has('prim_delete') && ! $tools->contains(fn ($tool): bool => $tool instanceof ToolSearch)
                && str_contains($found, 'prim_delete') && str_contains($found, 'input_schema')
                && str_contains($ran, 'called terrain_terraform');
        });
    });

    test('a loaded tool asked through them is never lost', function () {
        [$avatar, $token] = connectedAvatar();
        config(['assistant-mcp-engine.tool_search.threshold' => 3, 'assistant-mcp-engine.tool_search.loaded' => ['walk_to']]);
        $avatar->assistant->update(['options' => ['ai' => ['models' => [
            modelRow('conversation', AssistantAiModelOption::create(['provider' => 'hetzner', 'model' => 'zai-org/GLM-5.3-Flash'])->id),
        ]]]]);
        PersonalAssistant::fake(['Ok.']);

        postInWorld($avatar, $token, ['sender' => ['handler' => true]])->assertOk();

        PersonalAssistant::assertPrompted(function (AgentPrompt $prompt): bool {
            $tools = collect($prompt->agent->tools())->keyBy(fn ($tool): string => $tool->name());
            $found = json_decode((string) $tools['find_tools']->handle(new \Laravel\Ai\Tools\Request(['query' => 'walk_to'])), true);
            $ran = (string) $tools['call_tool']->handle(new \Laravel\Ai\Tools\Request(['name' => 'walk_to', 'arguments' => ['x' => 1, 'y' => 2]]));

            return $tools->has('walk_to')
                && ($found[0]['name'] ?? null) === 'walk_to' && isset($found[0]['loaded']) && ! isset($found[0]['input_schema'])
                && str_contains($ran, 'called walk_to');
        });
    });

    test('the assistant\'s own tools are named by the search', function () {
        [$avatar, $token] = connectedAvatar();
        config(['assistant-mcp-engine.tool_search.threshold' => 3, 'assistant-mcp-engine.tool_search.loaded' => []]);
        $avatar->assistant->update(['options' => ['ai' => ['models' => [
            modelRow('conversation', AssistantAiModelOption::create(['provider' => 'hetzner', 'model' => 'zai-org/GLM-5.3-Flash'])->id),
        ]]]]);
        PersonalAssistant::fake(['Ok.']);

        postInWorld($avatar, $token, ['sender' => ['handler' => true]])->assertOk();

        PersonalAssistant::assertPrompted(function (AgentPrompt $prompt): bool {
            $tools = collect($prompt->agent->tools())->keyBy(fn ($tool): string => $tool->name());
            $found = json_decode((string) $tools['find_tools']->handle(new \Laravel\Ai\Tools\Request(['query' => 'create_memory'])), true);

            return $tools->has('create_memory')
                && ($found[0]['name'] ?? null) === 'create_memory' && isset($found[0]['loaded']);
        });
    });
});

describe('web search', function () {
    test('an assistant with web search on searches for its handler, never for a visitor', function () {
        [$avatar, $token] = connectedAvatar();
        $avatar->assistant->update(['options' => ['ai' => ['web_search' => true]]]);
        PersonalAssistant::fake(['Ok.', 'Hi.']);
        $searches = fn (AgentPrompt $prompt): bool => collect($prompt->agent->tools())->contains(fn ($tool): bool => $tool instanceof WebSearch);

        postInWorld($avatar, $token, ['sender' => ['handler' => true], 'text' => 'Handler here.'])->assertOk();
        postInWorld($avatar, $token, ['conversation' => 'im-visitor', 'sender' => ['name' => 'Bob Visitor', 'id' => '99999999-2222-3333-4444-555555555555'], 'text' => 'Visitor here.'])->assertOk();

        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, 'Handler here.') && $searches($prompt));
        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, 'Visitor here.') && ! $searches($prompt));
    });
});

describe('model limits', function () {
    test('the model row bounds the answer and sets when the conversation is summarised', function () {
        [$avatar, $token] = connectedAvatar();
        $sonnet = AssistantAiModelOption::create(['provider' => 'anthropic', 'model' => 'claude-sonnet-5-5'])->id;
        $avatar->assistant->update(['options' => ['ai' => ['models' => [
            [...modelRow('conversation', $sonnet), 'input_limit' => 1100, 'output_limit' => 64000],
        ]]]]);
        config(['assistant-mcp-engine.in_world.reserve_tokens' => 1000, 'assistant-mcp-engine.in_world.keep_tokens' => 25]);
        ConversationSummary::fake(fn (): string => 'They planned a build.');
        PersonalAssistant::fake(fn (): string => str_repeat('A long answer. ', 5));

        foreach (range(1, 4) as $turn) {
            postInWorld($avatar, $token, ['text' => "Message {$turn}: ".str_repeat('words ', 10)])->assertOk();
        }

        // 100 tokens of room at 4 characters each: summarised once the turns pass 400 characters.
        expect(AssistantAvatarConversation::first()->summary)->toBe('They planned a build.');
        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->agent->maxTokens() === 64000);
        ConversationSummary::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains((string) $prompt->agent->instructions(), '## People and voice'));
    });

    test('the reasoning effort of the row goes to its own OpenAI-compatible provider only', function () {
        [$avatar, $token] = connectedAvatar();
        $glm = AssistantAiModelOption::create(['provider' => 'hetzner', 'model' => 'zai-org/GLM-5.3-Flash'])->id;
        $sonnet = AssistantAiModelOption::create(['provider' => 'openrouter', 'model' => 'anthropic/claude-sonnet-5.5'])->id;
        $avatar->assistant->update(['options' => ['ai' => ['models' => [
            [...modelRow('conversation', $glm), 'reasoning_effort' => 'low'], modelRow('failover', $sonnet),
        ]]]]);
        PersonalAssistant::fake(['Ok.']);

        postInWorld($avatar, $token, ['sender' => ['handler' => true]])->assertOk();

        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => ($prompt->agent->providerOptions('hetzner')['reasoning_effort'] ?? null) === 'low'
            && ! array_key_exists('reasoning_effort', $prompt->agent->providerOptions('openrouter')));
    });

    test('the reasoning effort of the row reaches a provider called with the assistant\'s own key', function () {
        [$avatar, $token] = connectedAvatar();
        $avatar->assistant->update([
            'provider_keys' => ['hetzner' => 'own-key'],
            'options' => ['ai' => ['models' => [[
                ...modelRow('conversation', AssistantAiModelOption::create(['provider' => 'hetzner', 'model' => 'zai-org/GLM-5.3-Flash'])->id),
                'reasoning_effort' => 'low',
            ]]]],
        ]);
        Http::fake(['https://inference.hetzner.com/v1/*' => Http::response([
            'id' => 'chatcmpl-1', 'object' => 'chat.completion', 'model' => 'zai-org/GLM-5.3-Flash',
            'choices' => [['index' => 0, 'finish_reason' => 'stop', 'message' => ['role' => 'assistant', 'content' => 'Ok.']]],
            'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 4, 'total_tokens' => 14],
        ])]);

        postInWorld($avatar, $token, ['sender' => ['handler' => true]])->assertJson(['status' => 'ok']);

        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer own-key')
            && ($request->data()['reasoning_effort'] ?? null) === 'low');
    });

    test('without limits, the configured bounds hold', function () {
        config(['assistant-mcp-engine.in_world.compact_at' => 300, 'assistant-mcp-engine.in_world.keep' => 100]);

        expect(ConversationCompactor::bounds(null))->toBe([300, 100])
            ->and(ConversationCompactor::bounds(450000))->toBe([(450000 - 60000) * 4, 20000 * 4]);
    });

    test("an answer's text counts once in the size, its tool calls and results too", function () {
        config(['assistant-mcp-engine.in_world.compact_at' => 3000, 'assistant-mcp-engine.in_world.keep' => 100]);
        [$avatar] = connectedAvatar();
        $holder = $avatar->conversations()->create(['key' => 'local']);
        $conversation = app(\Laravel\Ai\Contracts\ConversationStore::class)->storeConversation($holder->getMorphClass(), $holder->getKey(), 'Test');
        $holder->update(['conversation_id' => $conversation]);
        $answer = str_repeat('a', 1400);
        $row = fn (string $role, string $content, array $steps): array => [
            'id' => (string) \Illuminate\Support\Str::uuid7(), 'conversation_id' => $conversation, 'participant_type' => $holder->getMorphClass(),
            'participant_id' => $holder->getKey(), 'agent' => 'test', 'role' => $role, 'content' => $content, 'attachments' => '[]',
            'steps' => json_encode($steps), 'usage' => '[]', 'meta' => '[]', 'status' => 'completed', 'created_at' => now(), 'updated_at' => now(),
        ];
        \Illuminate\Support\Facades\DB::table('agent_conversation_messages')->insert($row('user', str_repeat('u', 100), []));
        \Illuminate\Support\Facades\DB::table('agent_conversation_messages')->insert($row('assistant', $answer, [
            ['content' => '', 'tool_calls' => [['id' => 'c1', 'name' => 'get_status', 'arguments' => [], 'result_id' => 'c1', 'result' => str_repeat('r', 300)]], 'reasoning' => str_repeat('t', 500), 'replay_blocks' => [], 'provider_tool_calls' => []],
            ['content' => $answer, 'tool_calls' => [], 'reasoning' => '', 'replay_blocks' => [], 'provider_tool_calls' => []],
        ]));

        // 100 + 1400 + the tool call and its 300-character result: under 3000 (the text counted twice would pass it).
        expect(ConversationCompactor::due($holder->refresh(), $conversation))->toBeFalse();

        config(['assistant-mcp-engine.in_world.compact_at' => 1700]);
        expect(ConversationCompactor::due($holder, $conversation))->toBeTrue();
    });
});

describe('the reply', function () {
    test('a connector reading lines gets the reply alone: what the model wrote before its tools is not sent', function () {
        [$avatar, $token] = connectedAvatar();
        twoStepAnthropic($avatar->assistant, 'get_status', before: "[im] Gudule Lapointe :\nJe regarde ça, un instant.");

        $lines = streamInWorld($avatar, $token);

        expect($lines)->toHaveCount(1)
            ->and($lines[0])->toMatchArray(['type' => 'reply', 'reply' => 'Voici les images.', 'status' => 'ok'])
            ->and($lines[0])->toHaveKeys(['conversation_id', 'elapsed_ms']);
    });

    test('no first line when nothing was written before the tools, or a tool already said it', function (string $before, array $input) {
        [$avatar, $token] = connectedAvatar();
        twoStepAnthropic($avatar->assistant, 'chat', $input, $before);

        $lines = streamInWorld($avatar, $token, ['conversation' => 'local', 'channel' => 'local', 'sender' => ['handler' => true]]);

        expect($lines)->toHaveCount(1)
            ->and($lines[0])->toMatchArray(['type' => 'reply', 'reply' => 'Voici les images.']);
    })->with([
        'nothing written' => ['', ['message' => 'On my way!']],
        'said by chat' => ['On my way!', ['message' => 'on my  way!']],
        'only markers' => ['%not_for_me%', []],
    ]);

    test('the lines written between tools reach no one: the person gets the result', function () {
        [$avatar, $token] = connectedAvatar();
        stepsAnthropic($avatar->assistant, [
            ['On y va, je trace la route.', 'get_status'],
            ['On remonte ta rue en la quittant.', 'get_status'],
            ['On y est : 1, petite rue des Bouchers.'],
        ]);

        $lines = streamInWorld($avatar, $token, ['sender' => ['handler' => true]]);

        expect(collect($lines)->map(fn (array $line): string => $line['text'] ?? $line['reply'])->all())
            ->toBe(['On y est : 1, petite rue des Bouchers.']);
    });

    test('every connector\'s avatar is told to work silently and announce only a background task', function () {
        [$avatar, $token] = connectedAvatar();
        PersonalAssistant::fake(['Oui.', 'Oui.']);

        streamInWorld($avatar, $token, ['text' => 'Lines?']);
        postInWorld($avatar, $token, ['text' => 'JSON?'])->assertOk();

        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => str_ends_with($prompt->prompt, 'Lines?')
            && str_contains((string) $prompt->agent->instructions(), 'Never announce what you are about to do'));
        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => str_ends_with($prompt->prompt, 'JSON?')
            && str_contains((string) $prompt->agent->instructions(), 'Never announce what you are about to do'));
    });

    test('a last step that is only a tool record: the step before answers, never twice', function (bool $lines, array $expected) {
        [$avatar, $token] = connectedAvatar();
        stepsAnthropic($avatar->assistant, [
            ['Je regarde.', 'get_status'],
            ['Voici mon plan. Je rédige les trois ?', 'get_status'],
            ['⟦tools used: get_status()⟧'],
        ]);

        $texts = $lines
            ? collect(streamInWorld($avatar, $token))->map(fn (array $line): string => $line['text'] ?? $line['reply'])->all()
            : [postInWorld($avatar, $token)->json('reply')];

        expect($texts)->toBe($expected);
    })->with([
        'JSON' => [false, ['Voici mon plan. Je rédige les trois ?']],
        'lines' => [true, ['Voici mon plan. Je rédige les trois ?']],
    ]);

    test('a last step that is only a tool record after a first line: that line is the reply, said once', function () {
        [$avatar, $token] = connectedAvatar();
        stepsAnthropic($avatar->assistant, [['Le banc est au 120,130.', 'get_status'], ['⟦tools used: get_status()⟧']]);

        expect(collect(streamInWorld($avatar, $token))->map(fn (array $line): string => $line['text'] ?? $line['reply'])->all())
            ->toBe(['Le banc est au 120,130.']);
    });

    test('a call to a tool it does not have is told so, and the turn goes on', function () {
        [$avatar, $token] = connectedAvatar();
        stepsAnthropic($avatar->assistant, [['', 'no_such_tool'], ['Pardon, je repars de get_status.']]);

        expect(postInWorld($avatar, $token, ['sender' => ['handler' => true]])->assertOk()->json('reply'))->toBe('Pardon, je repars de get_status.');
        Http::assertSent(fn ($request): bool => str_contains($request->url(), 'anthropic.com')
            && str_contains($request->body(), "Tool 'no_such_tool' does not exist. Available tools:") && str_contains($request->body(), 'get_status'));
    });

    test('a connector that does not ask for lines gets one JSON answer', function () {
        [$avatar, $token] = connectedAvatar();
        twoStepAnthropic($avatar->assistant, 'get_status');

        postInWorld($avatar, $token)->assertOk()->assertHeader('Content-Type', 'application/json')
            ->assertExactJsonStructure(['reply', 'status', 'conversation_id', 'elapsed_ms']);
    });
});

/**
 * An avatar whose only model is GLM on Hetzner, with no output limit of its own, and the answers Hetzner gives
 * in turn: [text, finish reason].
 *
 * @param  list<array{0: string, 1?: string}>  $answers
 */
function hetznerAvatar(array $answers, string $provider = 'hetzner'): array
{
    [$avatar, $token] = connectedAvatar();
    config(['ai.providers.hetzner.key' => 'hetzner-key', 'ai.providers.openrouter.key' => 'openrouter-key']);
    $model = $provider === 'openrouter' ? 'anthropic/claude-sonnet-5.5' : 'zai-org/GLM-5.3-Flash';
    $avatar->assistant->update(['options' => ['ai' => [
        'models' => [modelRow('conversation', AssistantAiModelOption::create(['provider' => $provider, 'model' => $model])->id)],
    ]]]);
    $sequence = Http::sequence();

    foreach ($answers as [$text, $finish]) {
        $sequence->push([
            'id' => 'chatcmpl-1', 'object' => 'chat.completion', 'model' => $model,
            'choices' => [['index' => 0, 'finish_reason' => $finish ?? 'stop', 'message' => ['role' => 'assistant', 'content' => $text, 'reasoning_content' => $text === '' ? str_repeat('thinking ', 50) : null]]],
            'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 4096, 'total_tokens' => 4106],
        ]);
    }

    Http::fake(['https://inference.hetzner.com/v1/*' => $sequence, 'https://openrouter.ai/*' => $sequence]);

    return [$avatar, $token];
}

/** The model calls of the turn, in order. */
function modelCalls(): \Illuminate\Support\Collection
{
    return collect(Http::recorded())->map(fn (array $pair) => $pair[0])
        ->filter(fn (Request $request): bool => str_ends_with($request->url(), '/chat/completions'))->values();
}

describe('an empty answer', function () {
    test('an answer cut before its first word is asked again once, and the second one goes out', function () {
        [$avatar, $token] = hetznerAvatar([['', 'length'], ['Voici le brouillon.', 'stop']]);

        postInWorld($avatar, $token, ['sender' => ['handler' => true], 'text' => 'Un brouillon pour Bob ?'])
            ->assertJson(['reply' => 'Voici le brouillon.', 'status' => 'ok']);

        expect(modelCalls())->toHaveCount(2)
            ->and(json_encode(modelCalls()[1]->data()['messages']))->toContain('was cut');
    });

    test('cut again, the handler hears plainly that the answer was cut, a visitor a short excuse', function (bool $handler, string $key) {
        [$avatar, $token] = hetznerAvatar([['', 'length'], ['', 'length']]);

        postInWorld($avatar, $token, ['sender' => ['handler' => $handler]])
            ->assertJson(['reply' => __($key), 'status' => 'failed']);

        expect(modelCalls())->toHaveCount(2);
    })->with([
        'the handler' => [true, 'avatars.in_world.answer_cut'],
        'a visitor' => [false, 'avatars.in_world.answer_cut_visitor'],
    ]);

    test('an answer that ends without a word nor an act is asked again too', function () {
        [$avatar, $token] = hetznerAvatar([['', 'stop'], ['Oui.', 'stop']]);

        postInWorld($avatar, $token)->assertJson(['reply' => 'Oui.', 'status' => 'ok']);
        expect(modelCalls())->toHaveCount(2);
    });

    test('a chosen silence stays one, and is not asked again', function () {
        [$avatar, $token] = hetznerAvatar([['%not_for_me%', 'stop']]);

        postInWorld($avatar, $token, ['conversation' => 'local', 'channel' => 'local'])->assertJson(['reply' => '%not_for_me%', 'status' => 'ok']);
        expect(modelCalls())->toHaveCount(1);
    });

    test('without a limit of its row, an answer may be as long as a thinking model needs, except where it is paid ahead', function (string $provider, int $tokens) {
        [$avatar, $token] = hetznerAvatar([['Ok.', 'stop']], $provider);

        postInWorld($avatar, $token)->assertOk();
        expect(modelCalls()[0]->data()['max_tokens'] ?? null)->toBe($tokens);
    })->with([
        'Hetzner' => ['hetzner', 64000],
        'OpenRouter, which holds credit for the longest answer' => ['openrouter', 4096],
    ]);
});

describe('a job never stops in the middle', function () {
    beforeEach(fn () => config(['ai.conversations.generate_title' => false]));

    /** The requests of the turn to the model, in order. */
    function anthropicCalls(): \Illuminate\Support\Collection
    {
        return collect(Http::recorded())->map(fn (array $pair) => $pair[0])
            ->filter(fn (Request $request): bool => $request->url() === 'https://api.anthropic.com/v1/messages')->values();
    }

    test('cut several times while it works, it goes on from where it stopped as long as it moves, then answers', function () {
        [$avatar, $token] = connectedAvatar();
        stepsAnthropic($avatar->assistant, [
            ['', 'get_status'], ['', null, [], 'max_tokens'],
            ['', 'get_status'], ['', null, [], 'max_tokens'],
            ['Voici le brouillon.'],
        ]);

        postInWorld($avatar, $token, ['sender' => ['handler' => true], 'text' => 'Écris le brouillon.'])
            ->assertJson(['reply' => 'Voici le brouillon.', 'status' => 'ok']);

        expect(anthropicCalls())->toHaveCount(5)
            ->and(json_encode(anthropicCalls()[2]->data()['messages']))->toContain('Go on with the work from where you stopped')
            ->and(json_encode(anthropicCalls()[2]->data()['messages']))->not->toContain('shortly');
    });

    test('a text cut in the middle never goes out as a finished answer', function () {
        [$avatar, $token] = connectedAvatar();
        stepsAnthropic($avatar->assistant, [['Voici le début du brouil', null, [], 'max_tokens'], ['Voici le brouillon entier.']]);

        postInWorld($avatar, $token)->assertJson(['reply' => 'Voici le brouillon entier.', 'status' => 'ok']);

        expect(json_encode(anthropicCalls()[1]->data()['messages'], JSON_UNESCAPED_UNICODE))->toContain('Voici le début du brouil');
    });

    test('a text cut in the middle every time, the handler hears it was cut, not that nothing was written', function () {
        [$avatar, $token] = connectedAvatar();
        stepsAnthropic($avatar->assistant, [['Voici le début', null, [], 'max_tokens'], ['Voici le début', null, [], 'max_tokens']]);

        $reply = postInWorld($avatar, $token, ['sender' => ['handler' => true]])
            ->assertJson(['reply' => __('avatars.in_world.answer_cut'), 'status' => 'failed'])->json('reply');

        expect($reply)->not->toContain('before I could write');
    });

    test('a tool call cut in the middle does not end the turn', function () {
        [$avatar, $token] = connectedAvatar();
        stepsAnthropic($avatar->assistant, [['', 'walk_to', ['x' => 1], 'max_tokens'], ['Fait.']]);

        postInWorld($avatar, $token)->assertJson(['reply' => 'Fait.', 'status' => 'ok']);
    });

    test('at its step limit the job goes on in the same turn, then answers', function () {
        [$avatar, $token] = connectedAvatar();
        config(['assistant-mcp-engine.in_world.max_steps' => 2]);
        stepsAnthropic($avatar->assistant, [['', 'get_status'], ['', 'get_status'], ['Le chemin est fait.']]);

        postInWorld($avatar, $token)->assertJson(['reply' => 'Le chemin est fait.', 'status' => 'ok']);

        expect(json_encode(anthropicCalls()[2]->data()['messages']))->toContain('used its 2 steps');
    });

    test('past the most rounds a job may be carried on, the handler hears plainly that it stopped', function () {
        [$avatar, $token] = connectedAvatar();
        config(['assistant-mcp-engine.in_world.max_steps' => 1, 'assistant-mcp-engine.carry_on.max_rounds' => 1]);
        stepsAnthropic($avatar->assistant, [['', 'get_status'], ['', 'get_status']]);

        postInWorld($avatar, $token, ['sender' => ['handler' => true]])
            ->assertJson(['reply' => __('avatars.in_world.too_long'), 'status' => 'failed']);
    });
});

describe('remarks on the way', function () {
    /** A route note of the walk « w1 » to Test, from the connector, as the person who asked for the walk. */
    function routeNote(AssistantAvatar $avatar, string $token, string $event, int $seq = 1, string $text = '[route] passing the Bourse'): TestResponse
    {
        return postInWorld($avatar, $token, ['kind' => 'note', 'text' => $text, 'route' => [
            'walk' => 'w1', 'event' => $event, 'seq' => $seq, 'occasion' => 'place', 'name' => 'Bourse',
            'from' => 'Poinçon', 'to' => 'Bourse', 'done_m' => 420, 'left_m' => 360,
        ]]);
    }

    test('a remark is said as herself, with her thread read and nothing stored; the arrival stores the walk in one note', function () {
        [$avatar, $token] = connectedAvatar();
        PersonalAssistant::fake(['On y va !', 'La Bourse, tu te souviens des marches ?', 'Arrivées.']);
        postInWorld($avatar, $token, ['text' => 'Emmène-moi à la Bourse.'])->assertJson(['status' => 'ok']);
        $stored = DB::table('agent_conversation_messages')->count();

        routeNote($avatar, $token, 'progress')->assertJson(['reply' => 'La Bourse, tu te souviens des marches ?', 'status' => 'ok']);

        expect(DB::table('agent_conversation_messages')->count())->toBe($stored);
        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, 'Silence is better')
            && $prompt->agent->tools() === [] && $prompt->agent->maxSteps() === 1
            && collect($prompt->agent->messages())->contains(fn ($m): bool => str_contains((string) $m->content, 'Emmène-moi à la Bourse.')));

        routeNote($avatar, $token, 'arrived', 2, '[route] arrived at the Bourse')->assertJson(['reply' => 'Arrivées.', 'status' => 'ok']);

        $note = DB::table('agent_conversation_messages')->where('role', 'user')->latest('created_at')->latest('id')->value('content');
        expect($note)->toContain('[walk] Poinçon → Bourse, 420 m')->toContain('« La Bourse, tu te souviens des marches ? »');
    });

    test('silence is a remark too', function () {
        [$avatar, $token] = connectedAvatar();
        PersonalAssistant::fake(['On y va !', '%not_for_me%']);
        postInWorld($avatar, $token, ['text' => 'On marche ?'])->assertOk();

        routeNote($avatar, $token, 'progress')->assertJson(['reply' => '', 'status' => 'ok']);
    });

    test('a remark behind a newer note, after the arrival, or while a person is answered is dropped', function () {
        [$avatar, $token] = connectedAvatar();
        PersonalAssistant::fake(['On y va !', 'Une remarque.', 'Arrivées.', 'Jamais dite.']);
        postInWorld($avatar, $token, ['text' => 'On marche ?'])->assertOk();

        routeNote($avatar, $token, 'progress', 2)->assertJson(['status' => 'ok']);
        routeNote($avatar, $token, 'progress', 1)->assertJson(['reply' => '', 'status' => 'skipped']);

        $conversation = AssistantAvatarConversation::first();
        $lock = Cache::lock("assistant-avatar-conversation:{$conversation->id}", 60);
        $lock->get();
        routeNote($avatar, $token, 'progress', 3)->assertJson(['reply' => '', 'status' => 'skipped']);
        expect($conversation->refresh()->pending)->toBeNull();
        $lock->release();

        routeNote($avatar, $token, 'arrived', 4)->assertJson(['reply' => 'Arrivées.']);
        routeNote($avatar, $token, 'progress', 5)->assertJson(['reply' => '', 'status' => 'skipped']);
    });

    test('a remark runs on her main model only, never the fallback', function () {
        [$avatar, $token] = connectedAvatar();
        config([
            'ai.providers.openai-compatible.url' => 'https://inference.test/v1', 'ai.providers.openai-compatible.key' => 'inference-key',
            'ai.providers.anthropic.key' => 'anthropic-key',
        ]);
        $avatar->assistant->update(['options' => ['ai' => ['models' => [
            modelRow('conversation', AssistantAiModelOption::create(['provider' => 'openai-compatible', 'model' => 'z-ai/glm-5.3-flash', 'label' => 'GLM'])->id),
            modelRow('failover', AssistantAiModelOption::create(['provider' => 'anthropic', 'model' => 'claude-sonnet-5-5', 'label' => 'Sonnet'])->id),
        ]]]]);
        $avatar->conversations()->create(['key' => 'im-11111111-2222-3333-4444-555555555555', 'conversation_id' => (string) Str::uuid()]);
        Http::fake(['https://inference.test/*' => Http::response(['error' => ['message' => 'overloaded']], 503), 'https://api.anthropic.com/*' => Http::response([], 500)]);

        routeNote($avatar, $token, 'progress')->assertJson(['reply' => '', 'status' => 'skipped']);

        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'anthropic'));
    });
});
