<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Tests\Fixtures\User;
use Magicoli\AssistantMcpEngine\Tests\TestCase;
use Spatie\Permission\Models\Role;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/**
 * A fresh member of $assistant's team: a Spatie role bound to that assistant (teams enabled), not
 * its owner.
 */
function memberOf(Assistant $assistant): User
{
    $user = User::factory()->create();

    setPermissionsTeamId($assistant->id);
    Role::firstOrCreate(['name' => 'member', 'guard_name' => 'web', 'team_id' => $assistant->id]);
    $user->assignRole('member');

    return $user;
}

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

        // An unknown method gets the JSON-RPC error a real 2025 server sends, e.g. for the 2026 discovery.
        return match (true) {
            $id === null => Http::response('', 202),
            $result === null => Http::response(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => -32601, 'message' => 'Method not found']]),
            default => Http::response(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result]),
        };
    }]);
}

/** @return array{0: User, 1: Assistant} */
function assistantWithOwner(): array
{
    $owner = User::factory()->create();

    return [$owner, Assistant::factory()->create(['owner_id' => $owner->id])];
}
