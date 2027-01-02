<?php

use DirectoryTree\ImapEngine\Laravel\Facades\Imap;
use DirectoryTree\ImapEngine\Testing\FakeFolder;
use DirectoryTree\ImapEngine\Testing\FakeMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Mcp\Request as McpRequest;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAiModelOption;
use Magicoli\AssistantMcpEngine\Models\AssistantMailAccount;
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
/**
 * A fake MCP server at $url with CONNECTOR_TOOLS; a call answers with $callContent when given, else a
 * text naming the call. With $discovery, it speaks the 2026 protocol (server/discover) instead of 2025.
 */
function fakeConnector(string $url, ?array $callContent = null, bool $discovery = false, array $moreTools = []): void
{
    Http::fake([$url => function (Request $request) use ($callContent, $discovery, $moreTools) {
        $message = $request->data();
        $id = $message['id'] ?? null;

        $result = match ($message['method'] ?? null) {
            'initialize' => [
                'protocolVersion' => '2025-06-18',
                'capabilities' => ['tools' => (object) []],
                'serverInfo' => ['name' => 'fake-connector', 'version' => '1'],
            ],
            'server/discover' => $discovery ? [
                'supportedVersions' => ['2026-07-28'],
                'capabilities' => ['tools' => (object) []],
                '_meta' => ['io.modelcontextprotocol/serverInfo' => ['name' => 'fake-connector', 'version' => '1']],
            ] : null,
            'tools/list' => ['tools' => array_map(fn (string $name): array => [
                'name' => $name,
                'description' => "Does {$name}.",
                'inputSchema' => ['type' => 'object', 'properties' => ['message' => ['type' => 'string']]],
            ], [...CONNECTOR_TOOLS, ...$moreTools])],
            'tools/call' => ['content' => $callContent ?? [[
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

/** A mail account whose fake mailbox has an inbox with one message, plus the given folders. */
function mailAccountWith(array $folders, array $attributes = []): AssistantMailAccount
{
    $account = AssistantMailAccount::factory()->for(User::factory())->sharedWith(Assistant::factory()->create())->create(['signature' => 'Cheers, Jamie', ...$attributes]);

    Imap::fake($account->connectionName(), folders: [
        new FakeFolder(path: 'INBOX', messages: [
            new FakeMessage(uid: 3, contents: "From: maria@example.com\r\nSubject: Question\r\nMessage-ID: <abc123@example.com>\r\n\r\nHow are you?"),
        ]),
        ...$folders,
    ]);

    return $account;
}

/** @return array<string, mixed> */
function callMailTool(string $tool, AssistantMailAccount $account, array $arguments = []): array
{
    $response = (new $tool($account->user, $account->assistants->first()))->handle(new McpRequest([
        'mail_account_id' => $account->id, 'to' => 'maria@example.com', 'subject' => 'Re: Question', 'body' => 'Very well.',
        ...$arguments,
    ]));

    return ['error' => $response->isError(), 'text' => (string) $response->content(), 'json' => json_decode((string) $response->content(), true)];
}

/**
 * Puts the assistant on a fake Anthropic whose first step says something, then calls this tool, and
 * whose second step gives the answer.
 */
function twoStepAnthropic(Assistant $assistant, string $tool, array $input = [], string $before = 'The page is scanned. Let me see its images.'): void
{
    stepsAnthropic($assistant, [[$before, $tool, $input], ['Voici les images.']]);
}

/**
 * Puts the assistant on a fake Anthropic that answers with these steps, in order: each says its text
 * (none when empty), then calls its tool when it names one.
 *
 * @param  list<array{0: string, 1?: string, 2?: array<string, mixed>}>  $steps
 */
function stepsAnthropic(Assistant $assistant, array $steps): void
{
    config(['ai.providers.anthropic.key' => 'anthropic-key']);
    $assistant->update(['options' => array_replace_recursive($assistant->options ?? [], ['ai' => [
        'models' => [modelRow('conversation', AssistantAiModelOption::firstOrCreate(['provider' => 'anthropic', 'model' => 'claude-sonnet-5-5'], ['label' => 'Sonnet'])->id)],
    ]])]);
    $sequence = Http::sequence();

    foreach ($steps as $index => $step) {
        $tool = $step[1] ?? null;
        $content = [
            ...($step[0] !== '' ? [['type' => 'text', 'text' => $step[0]]] : []),
            ...($tool ? [['type' => 'tool_use', 'id' => "toolu_{$index}", 'name' => $tool, 'input' => (object) ($step[2] ?? [])]] : []),
        ];
        $sequence->push([
            'id' => "msg_{$index}", 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-sonnet-5-5',
            'content' => $content, 'stop_reason' => $step[3] ?? ($tool ? 'tool_use' : 'end_turn'), 'usage' => ['input_tokens' => 40, 'output_tokens' => 12],
        ]);
    }

    Http::fake(['https://api.anthropic.com/*' => $sequence]);
}

/**
 * One row of an assistant's Models table ('ai.models').
 *
 * @return array{use: string, scope: string, option_id: int}
 */
function modelRow(string $use, int $optionId, string $scope = 'all'): array
{
    return ['use' => $use, 'scope' => $scope, 'option_id' => $optionId];
}
