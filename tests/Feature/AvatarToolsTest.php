<?php

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Tools\Request as ToolRequest;
use Magicoli\AssistantMcpEngine\Ai\Agents\PersonalAssistant;
use Magicoli\AssistantMcpEngine\Ai\Tools\AvatarTool;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;
use Magicoli\AssistantMcpEngine\Tests\Fixtures\User;

/** The tools a fake connector offers: two always-offered, two of the host role, two of no role. */
const CONNECTOR_TOOLS = ['get_status', 'avatars_nearby', 'chat', 'walk_to', 'prim_delete', 'terrain_terraform'];

/**
 * Answers MCP requests at $url like a connector does: initialize, tools/list with CONNECTOR_TOOLS,
 * and tools/call with a line naming the tool and its arguments.
 */
function fakeConnector(string $url): void
{
    Http::fake([$url => function (Request $request) {
        $message = $request->data();
        $id = $message['id'] ?? null;

        $result = match ($message['method'] ?? null) {
            'initialize' => [
                'protocolVersion' => '2025-06-18',
                'capabilities' => ['tools' => (object) []],
                'serverInfo' => ['name' => 'fake-connector', 'version' => '1'],
            ],
            'tools/list' => ['tools' => array_map(fn (string $name): array => [
                'name' => $name,
                'description' => "Does {$name}.",
                'inputSchema' => ['type' => 'object', 'properties' => ['message' => ['type' => 'string']]],
            ], CONNECTOR_TOOLS)],
            'tools/call' => ['content' => [[
                'type' => 'text',
                'text' => "called {$message['params']['name']} ".json_encode($message['params']['arguments'] ?? []),
            ]]],
            default => null,
        };

        return $id === null
            ? Http::response('', 202)
            : Http::response(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result]);
    }]);
}

/** @return array{0: User, 1: Assistant} */
function assistantWithOwner(): array
{
    $owner = User::factory()->create();

    return [$owner, Assistant::factory()->create(['owner_id' => $owner->id])];
}

/** @return array<int, string> */
function avatarToolNames(PersonalAssistant $agent): array
{
    return collect($agent->tools())
        ->filter(fn (mixed $tool): bool => $tool instanceof AvatarTool)
        ->map(fn (AvatarTool $tool): string => $tool->name())
        ->values()
        ->all();
}

describe('connector tools', function () {
    test('an enabled avatar brings its role tools, never the whole connector list', function () {
        [$owner, $assistant] = assistantWithOwner();
        AssistantAvatar::factory()->for($assistant)->create([
            'connector_url' => 'http://connector.test/mcp',
            'connector_token' => 'connector-secret',
        ]);
        fakeConnector('http://connector.test/mcp');

        expect(avatarToolNames(new PersonalAssistant($owner, $assistant)))
            ->toBe(['get_status', 'avatars_nearby', 'chat', 'walk_to']);

        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer connector-secret'));
    });

    test('extra tools are added to the role, and no role keeps the always-offered ones', function () {
        [$owner, $assistant] = assistantWithOwner();
        AssistantAvatar::factory()->for($assistant)->create([
            'connector_url' => 'http://connector.test/mcp',
            'tool_role' => null,
            'extra_tools' => ['prim_delete', 'not_on_this_connector'],
        ]);
        fakeConnector('http://connector.test/mcp');

        expect(avatarToolNames(new PersonalAssistant($owner, $assistant)))
            ->toBe(['get_status', 'avatars_nearby', 'prim_delete']);
    });

    test('a disabled avatar brings nothing and its connector is not called', function () {
        [$owner, $assistant] = assistantWithOwner();
        AssistantAvatar::factory()->for($assistant)->create(['enabled' => false]);
        Http::fake();

        expect(avatarToolNames(new PersonalAssistant($owner, $assistant)))->toBe([]);
        Http::assertNothingSent();
    });

    test('with several avatars, each tool says which avatar it drives', function () {
        [$owner, $assistant] = assistantWithOwner();
        $kimbe = AssistantAvatar::factory()->for($assistant)->create([
            'login_uri' => 'http://kimbe.red:3405', 'first_name' => 'Pam', 'last_name' => 'Molly',
            'connector_url' => 'http://kimbe-connector.test/mcp',
        ]);
        $speculoos = AssistantAvatar::factory()->for($assistant)->create([
            'login_uri' => 'http://speculoos.world:8002', 'first_name' => 'Pam', 'last_name' => 'Molly',
            'connector_url' => 'http://speculoos-connector.test/mcp',
        ]);
        fakeConnector('http://kimbe-connector.test/mcp');
        fakeConnector('http://speculoos-connector.test/mcp');

        $agent = new PersonalAssistant($owner, $assistant);
        $chat = collect($agent->tools())->first(fn (mixed $tool): bool => $tool instanceof AvatarTool
            && $tool->name() === "avatar{$speculoos->id}_chat");

        expect(avatarToolNames($agent))->toContain("avatar{$kimbe->id}_chat", "avatar{$speculoos->id}_walk_to")
            ->and($chat->description())->toBe('[Pam Molly @ speculoos.world:8002] Does chat.')
            ->and((string) $agent->instructions())->toContain('Pam Molly @ kimbe.red:3405', "avatar{$speculoos->id}_");
    });

    test('an unreachable connector only takes its own tools away', function () {
        [$owner, $assistant] = assistantWithOwner();
        AssistantAvatar::factory()->for($assistant)->create(['connector_url' => 'http://down.test/mcp']);
        Http::fake(['http://down.test/mcp' => fn () => throw new ConnectionException('Connection refused')]);

        $tools = collect((new PersonalAssistant($owner, $assistant))->tools());

        expect($tools)->not->toBeEmpty()
            ->and($tools->filter(fn (mixed $tool): bool => $tool instanceof AvatarTool))->toBeEmpty();
    });

    test('a tool call reaches the connector by its own name', function () {
        [$owner, $assistant] = assistantWithOwner();
        AssistantAvatar::factory()->for($assistant)->create(['connector_url' => 'http://connector.test/mcp']);
        fakeConnector('http://connector.test/mcp');

        $chat = collect((new PersonalAssistant($owner, $assistant))->tools())
            ->first(fn (mixed $tool): bool => $tool instanceof AvatarTool && $tool->name() === 'chat');

        expect($chat->handle(new ToolRequest(['message' => 'Hello'])))->toBe('called chat {"message":"Hello"}');
    });
});

describe('model request', function () {
    test('the provider gets its options and the avatar tools, never the others', function () {
        config([
            'ai.providers.openai-compatible.url' => 'https://inference.test/v1',
            'ai.providers.openai-compatible.key' => 'inference-key',
            'ai.providers.openai-compatible.options' => ['reasoning_effort' => 'low'],
        ]);
        [$owner, $assistant] = assistantWithOwner();
        AssistantAvatar::factory()->for($assistant)->create(['connector_url' => 'http://connector.test/mcp']);
        fakeConnector('http://connector.test/mcp');
        Http::fake(['https://inference.test/v1/*' => Http::response([
            'id' => 'chatcmpl-1',
            'object' => 'chat.completion',
            'model' => 'z-ai/glm-5.3-flash',
            'choices' => [['index' => 0, 'finish_reason' => 'stop', 'message' => ['role' => 'assistant', 'content' => 'Done.']]],
            'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 2, 'total_tokens' => 12],
        ])]);

        $response = (new PersonalAssistant($owner, $assistant))
            ->prompt('Say hello in local chat.', provider: 'openai-compatible', model: 'z-ai/glm-5.3-flash');

        expect($response->text)->toBe('Done.');

        Http::assertSent(function (Request $request): bool {
            if (! str_starts_with($request->url(), 'https://inference.test/v1')) {
                return false;
            }

            $names = collect($request['tools'] ?? [])->pluck('function.name');

            return $request['reasoning_effort'] === 'low'
                && $request['model'] === 'z-ai/glm-5.3-flash'
                && $names->contains('chat')
                && ! $names->contains('prim_delete')
                && ! $names->contains('terrain_terraform');
        });
    });

    test('a provider without options gets none', function () {
        expect((new PersonalAssistant)->providerOptions(Lab::Anthropic))->toBe([])
            ->and((new PersonalAssistant)->providerOptions('openai-compatible'))->toBe([]);
    });
});
