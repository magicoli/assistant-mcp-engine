<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Magicoli\AssistantMcpEngine\Ai\Agents\PersonalAssistant;
use Magicoli\AssistantMcpEngine\Ai\InWorld\InWorldMessage;
use Magicoli\AssistantMcpEngine\Ai\Tools\McpServerTool;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;
use Magicoli\AssistantMcpEngine\Models\AssistantMcpServer;

/** @return array<int, string> */
function mcpServerToolNames(PersonalAssistant $agent): array
{
    return collect($agent->tools())
        ->filter(fn (mixed $tool): bool => $tool instanceof McpServerTool)
        ->map(fn (McpServerTool $tool): string => $tool->name())
        ->values()
        ->all();
}

describe('an external MCP server of an assistant', function () {
    test('brings its tools, named after the server, called with the server token', function () {
        [$owner, $assistant] = assistantWithOwner();
        $server = AssistantMcpServer::create([
            'assistant_id' => $assistant->id, 'name' => 'wordup', 'url' => 'http://wordup.test/mcp', 'token' => 'server-secret',
        ]);
        fakeConnector('http://wordup.test/mcp');

        expect(mcpServerToolNames(new PersonalAssistant($owner, $assistant)))
            ->toBe(array_map(fn (string $name): string => "wordup_{$name}", CONNECTOR_TOOLS))
            ->and($server->toArray())->not->toHaveKey('token');

        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer server-secret'));
    });

    test("signs in with the assistant's Nextcloud account when set to, and stays out without one", function () {
        [$owner, $assistant] = assistantWithOwner();
        AssistantMcpServer::create([
            'assistant_id' => $assistant->id, 'name' => 'nextcloud', 'url' => 'http://deck.test/mcp', 'nextcloud_account' => true,
        ]);
        fakeConnector('http://deck.test/mcp');

        expect(mcpServerToolNames(new PersonalAssistant($owner, $assistant)))->toBe([]);
        Http::assertNothingSent();

        $assistant->update(['nextcloud_login' => 'nelly.turing', 'nextcloud_password' => 'app-password']);

        expect(mcpServerToolNames(new PersonalAssistant($owner, $assistant->fresh())))->toContain('nextcloud_chat');
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Basic '.base64_encode('nelly.turing:app-password')));
    });

    test('waits as long as its row allows for a slow tool, 60 seconds without one', function () {
        [$owner, $assistant] = assistantWithOwner();
        $timeouts = [];
        Http::fake(function (Request $request, array $options) use (&$timeouts) {
            $timeouts[parse_url($request->url(), PHP_URL_HOST)][] = (int) ($options['timeout'] ?? 0);

            return null;
        });
        AssistantMcpServer::create(['assistant_id' => $assistant->id, 'name' => 'workshop', 'url' => 'http://workshop.test/mcp', 'timeout' => 900]);
        AssistantMcpServer::create(['assistant_id' => $assistant->id, 'name' => 'wordup', 'url' => 'http://wordup.test/mcp']);
        fakeConnector('http://workshop.test/mcp');
        fakeConnector('http://wordup.test/mcp');

        mcpServerToolNames(new PersonalAssistant($owner, $assistant));

        expect(array_unique($timeouts['workshop.test']))->toBe([900])
            ->and(array_unique($timeouts['wordup.test']))->toBe([60]);
    });

    test('still brings its tools when it refuses the newest handshake the way the Python MCP SDK does', function () {
        [$owner, $assistant] = assistantWithOwner();
        AssistantMcpServer::create(['assistant_id' => $assistant->id, 'name' => 'workshop', 'url' => 'http://workshop.test/mcp', 'token' => 'shared']);
        Http::fake(['http://workshop.test/mcp' => function (Request $request) {
            $message = $request->data();
            $version = $request->header('MCP-Protocol-Version')[0] ?? null;

            // A transport-level refusal: 400, and an id that is not the request's.
            if ($version === '2026-07-28' || ($message['method'] ?? null) === 'server/discover') {
                return Http::response(['jsonrpc' => '2.0', 'id' => 'server-error', 'error' => ['code' => -32600, 'message' => 'Bad Request: Unsupported protocol version']], 400);
            }

            return match ($message['method'] ?? null) {
                'initialize' => Http::response(['jsonrpc' => '2.0', 'id' => $message['id'], 'result' => [
                    'protocolVersion' => $message['params']['protocolVersion'],
                    'capabilities' => ['tools' => (object) []],
                    'serverInfo' => ['name' => 'mcp-server-commands', 'version' => '0.8.2'],
                ]]),
                'tools/list' => Http::response(['jsonrpc' => '2.0', 'id' => $message['id'], 'result' => ['tools' => [
                    ['name' => 'run_process', 'description' => 'Run a process.', 'inputSchema' => ['type' => 'object', 'properties' => ['command_line' => ['type' => 'string']]]],
                ]]]),
                default => Http::response('', 202),
            };
        }]);

        expect(mcpServerToolNames(new PersonalAssistant($owner, $assistant)))->toBe(['workshop_run_process']);
    });

    test('signs in with HTTP Basic when its token is a login and password', function () {
        [$owner, $assistant] = assistantWithOwner();
        $server = AssistantMcpServer::create([
            'assistant_id' => $assistant->id, 'name' => 'wordpress', 'url' => 'http://wp.test/mcp', 'token_type' => 'basic', 'token' => 'nelly.turing:app pass word',
        ]);
        fakeConnector('http://wp.test/mcp');

        expect(mcpServerToolNames(new PersonalAssistant($owner, $assistant)))->toContain('wordpress_chat')
            ->and($server->toArray())->not->toHaveKey('token');
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Basic '.base64_encode('nelly.turing:app pass word')));
    });

    test('brings nothing when disabled, nor when it does not answer, and the conversation goes on', function () {
        [$owner, $assistant] = assistantWithOwner();
        AssistantMcpServer::create(['assistant_id' => $assistant->id, 'name' => 'off', 'url' => 'http://off.test/mcp', 'enabled' => false]);
        AssistantMcpServer::create(['assistant_id' => $assistant->id, 'name' => 'down', 'url' => 'http://down.test/mcp']);
        Http::fake(['http://down.test/*' => Http::response('', 500)]);

        expect(mcpServerToolNames(new PersonalAssistant($owner, $assistant)))->toBe([]);
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'off.test'));
    });

    test('in-world, its tools come only with a message from the handler', function () {
        [$owner, $assistant] = assistantWithOwner();
        $avatar = AssistantAvatar::factory()->for($assistant)->create(['enabled' => false]);
        AssistantMcpServer::create(['assistant_id' => $assistant->id, 'name' => 'wordup', 'url' => 'http://wordup.test/mcp']);
        fakeConnector('http://wordup.test/mcp');
        $message = fn (bool $fromHandler): InWorldMessage => new InWorldMessage($avatar, 'im', 'im', 'Bob Visitor', null, 'Hi!', $fromHandler);

        expect(mcpServerToolNames(new PersonalAssistant($owner, $assistant, $message(false))))->toBe([])
            ->and(mcpServerToolNames(new PersonalAssistant($owner, $assistant, $message(true))))->toContain('wordup_chat');
    });
});
