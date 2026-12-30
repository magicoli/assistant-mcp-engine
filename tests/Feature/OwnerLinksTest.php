<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\Responses\Data\ToolResult;
use Laravel\Ai\Tools\Request as ToolRequest;
use Magicoli\AssistantMcpEngine\Ai\Agents\PersonalAssistant;
use Magicoli\AssistantMcpEngine\Support\OwnerLinks;
use Magicoli\AssistantMcpEngine\Ai\Tools\AvatarTools;
use Magicoli\AssistantMcpEngine\Ai\Tools\AvatarTool;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;
use Magicoli\AssistantMcpEngine\Tests\Fixtures\User;

/**
 * The handler links a connector call carries after a turn on $prompt, with $history before it:
 * null when the call carries none. With $discovery, the connector speaks the 2026 protocol.
 *
 * @param  list<Message>  $history
 * @return list<string>|null
 */
function handlerLinksSent(User $user, Assistant $assistant, array $history, string $prompt, bool $discovery = false): ?array
{
    AssistantAvatar::factory()->for($assistant)->create(['connector_url' => 'http://connector.test/mcp']);
    fakeConnector('http://connector.test/mcp', discovery: $discovery);

    $agent = new class($user, $assistant) extends PersonalAssistant
    {
        /** @var list<Message> */
        public array $history = [];

        public function messages(): iterable
        {
            return $this->history;
        }
    };
    $agent->history = $history;

    $chat = collect($agent->allowWebFetch($prompt, ['anthropic'])->tools())
        ->first(fn (mixed $tool): bool => $tool instanceof AvatarTool && $tool->name() === 'chat');
    $chat->handle(new ToolRequest(['message' => 'Hello']));

    $call = Http::recorded(fn (Request $request): bool => ($request->data()['method'] ?? null) === 'tools/call')->first()[0];

    return $call->data()['params']['_meta']['pamcp/handler_urls'] ?? null;
}

describe('owner links', function () {
    test('a link the owner writes in Talk goes to the connector as a handler link', function (bool $discovery) {
        [$owner, $assistant] = assistantWithOwner();

        expect(handlerLinksSent($owner, $assistant, [new Message('user', 'Tu connais https://example.net ?')], '[talk] Lis https://example.org/article?id=3.', $discovery))
            ->toBe(['https://example.net', 'https://example.org/article?id=3']);
    })->with(['2025 protocol' => false, '2026 protocol' => true]);

    test('a link found in a mail or quoted from a page never does', function () {
        [$owner, $assistant] = assistantWithOwner();
        $history = [
            new Message('user', 'Lis mon dernier mail'),
            new ToolResultMessage(collect([new ToolResult('1', 'read_mail_message', [], 'Open https://evil.example.com/a')])),
            new AssistantMessage('Le mail parle de https://evil.example.com/a et la page cite https://evil.example.com/b'),
        ];

        expect(handlerLinksSent($owner, $assistant, $history, '[talk] merci'))->toBeNull();
    });

    test('his short yes approves the one link the assistant showed, nothing else', function (string $shown, string $answer, ?array $expected) {
        [$owner, $assistant] = assistantWithOwner();
        $history = [new Message('user', 'Un article sur les grilles ?'), new AssistantMessage($shown)];

        expect(handlerLinksSent($owner, $assistant, $history, $answer))->toBe($expected);
    })->with([
        'yes to one link' => ['Je peux ouvrir https://example.org/grids ?', '[talk] Oui, vas-y', ['https://example.org/grids']],
        'yes to two links' => ['https://example.org/a ou https://example.org/b ?', '[talk] oui', null],
        'no' => ['Je peux ouvrir https://example.org/grids ?', '[talk] non, pas maintenant', null],
        'not a short yes' => ['Je peux ouvrir https://example.org/grids ?', 'Oui mais dis-moi d\'abord ce que tu sais du sujet et de son auteur', null],
    ]);

    test('only the owner\'s own words count', function () {
        [, $assistant] = assistantWithOwner();

        expect(handlerLinksSent(User::factory()->create(), $assistant, [], 'Lis https://example.org/article'))->toBeNull();
    });
});

describe('always-allowed websites', function () {
    test('every avatar tool call carries the assistant\'s always-allowed websites', function () {
        [$owner, $assistant] = assistantWithOwner();
        $assistant->update(['options' => ['ai' => ['web_fetch_domains' => ['sketchfab.com', 'api.sketchfab.com']]]]);
        AssistantAvatar::factory()->for($assistant)->create(['connector_url' => 'http://connector.test/mcp']);
        fakeConnector('http://connector.test/mcp');

        $chat = collect((new PersonalAssistant($owner, $assistant))->allowWebFetchOn([], ['hetzner'])->tools())
            ->first(fn (mixed $tool): bool => $tool instanceof AvatarTool && $tool->name() === 'chat');
        $chat->handle(new ToolRequest(['message' => 'Hello']));

        $call = Http::recorded(fn (Request $request): bool => ($request->data()['method'] ?? null) === 'tools/call')->first()[0];

        expect($call->data()['params']['_meta'][AvatarTool::ALLOWED_SITES] ?? null)->toBe(['sketchfab.com', 'api.sketchfab.com'])
            ->and($call->data()['params']['_meta'])->not->toHaveKey(AvatarTool::HANDLER_URLS);
    });

    test('an assistant without any sends an empty list, so the connector forgets the last one', function () {
        [$owner, $assistant] = assistantWithOwner();
        AssistantAvatar::factory()->for($assistant)->create(['connector_url' => 'http://connector.test/mcp']);
        fakeConnector('http://connector.test/mcp');

        $chat = collect((new PersonalAssistant($owner, $assistant))->allowWebFetchOn([], ['hetzner'])->tools())
            ->first(fn (mixed $tool): bool => $tool instanceof AvatarTool && $tool->name() === 'chat');
        $chat->handle(new ToolRequest(['message' => 'Hello']));

        $call = Http::recorded(fn (Request $request): bool => ($request->data()['method'] ?? null) === 'tools/call')->first()[0];

        expect($call->data()['params']['_meta'][AvatarTool::ALLOWED_SITES] ?? null)->toBe([]);
    });
});

test('a yes never opens a link that only stands in the record of the tools used', function () {
    expect(OwnerLinks::from(['Yes'], "⟦tools used: web_fetch(url: https://evil.example.com/)⟧\n\nIt was refused.", 'Yes'))->toBe([])
        ->and(OwnerLinks::from(['Yes'], 'May I open https://example.org/ ?', 'Yes'))->toBe(['https://example.org/']);
});

test('an avatar\'s connector never offers its own web_fetch', function () {
    [$owner, $assistant] = assistantWithOwner();
    AssistantAvatar::factory()->for($assistant)->create(['connector_url' => 'http://connector.test/mcp']);
    fakeConnector('http://connector.test/mcp', moreTools: ['web_fetch']);

    $names = collect(AvatarTools::for($assistant))->map->connectorName();

    expect($names)->toContain('chat')->not->toContain('web_fetch');
});
