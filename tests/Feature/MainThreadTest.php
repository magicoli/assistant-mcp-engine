<?php

use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Contracts\ConversationStore;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Prompts\AgentPrompt;
use Livewire\Livewire;
use Magicoli\AssistantMcpEngine\Ai\Agents\PersonalAssistant;
use Magicoli\AssistantMcpEngine\Filament\App\Pages\Chat;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;
use Magicoli\AssistantMcpEngine\Models\AssistantChat;

/** Signs in as the avatar's owner on the web chat of its assistant. */
function onTheWebChat(AssistantAvatar $avatar): void
{
    config(['queue.default' => 'sync', 'ai.conversations.generate_title' => false]);
    test()->actingAs($avatar->assistant->owner);
    Filament::setCurrentPanel(Filament::getPanel('app'));
    Filament::setTenant($avatar->assistant);
}

describe('the main thread', function () {
    test('the owner\'s in-world IM joins the web chat\'s thread; visitors and local chat keep their own', function () {
        [$avatar, $token] = connectedAvatar();
        PersonalAssistant::fake(fn (string $prompt): string => 'OK');
        onTheWebChat($avatar);

        Livewire::test(Chat::class)->fillForm(['message' => 'Salut depuis le web'])->call('send');
        $main = AssistantChat::between($avatar->assistant->owner, $avatar->assistant)->refresh()->main_conversation_id;

        $handler = postInWorld($avatar, $token, ['sender' => ['handler' => true], 'text' => 'Salut depuis le monde'])->assertOk();
        $visitor = postInWorld($avatar, $token, ['conversation' => 'im-other', 'sender' => ['name' => 'Bob Visitor', 'id' => '99999999-2222-3333-4444-555555555555']]);
        $local = postInWorld($avatar, $token, ['conversation' => 'local', 'channel' => 'local', 'sender' => ['handler' => true]]);

        expect($main)->not->toBeNull()
            ->and($handler->json('conversation_id'))->toBe($main)
            ->and($visitor->json('conversation_id'))->not->toBe($main)
            ->and($local->json('conversation_id'))->not->toBe($main);

        expect(DB::table('agent_conversation_messages')->where('conversation_id', $main)->where('role', 'user')->pluck('content')->implode("\n"))
            ->toContain('Salut depuis le web', 'Salut depuis le monde')->not->toContain('Bob Visitor');

        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, 'Salut depuis le monde')
            && str_contains((string) $prompt->agent->instructions(), 'your main thread'));
    });

    test('a new topic on the web stays apart, and the main thread opens again', function () {
        [$avatar] = connectedAvatar();
        PersonalAssistant::fake(fn (string $prompt): string => 'OK');
        onTheWebChat($avatar);

        $chat = Livewire::test(Chat::class)->fillForm(['message' => 'Dans le fil'])->call('send')->call('onStreamEnd', ['reason' => 'stop']);
        $chat->call('startNewConversation')->fillForm(['message' => 'Un autre sujet'])->call('send');
        $main = AssistantChat::between($avatar->assistant->owner, $avatar->assistant)->refresh()->main_conversation_id;

        expect(DB::table('agent_conversation_messages')->where('content', 'Dans le fil')->value('conversation_id'))->toBe($main)
            ->and(DB::table('agent_conversation_messages')->where('content', 'Un autre sujet')->value('conversation_id'))->not->toBe($main)
            ->and(collect(Livewire::test(Chat::class)->get('transcript'))->pluck('content')->all())->toContain('Dans le fil')->not->toContain('Un autre sujet')
            ->and($chat->call('onStreamEnd', ['reason' => 'stop'])->call('openMainThread')->get('conversationId'))->toBe($main);
    });

    test('a connector note joins the main thread as a note, not as the owner\'s words', function () {
        [$avatar, $token] = connectedAvatar();
        PersonalAssistant::fake(fn (string $prompt): string => 'OK');
        onTheWebChat($avatar);

        Livewire::test(Chat::class)->fillForm(['message' => 'Salut'])->call('send');
        $note = postInWorld($avatar, $token, ['sender' => ['handler' => true], 'kind' => 'note', 'text' => '[presence] Gudule is online.'])->assertOk();
        $main = AssistantChat::between($avatar->assistant->owner, $avatar->assistant)->refresh()->main_conversation_id;

        expect($note->json('conversation_id'))->toBe($main)
            ->and(DB::table('agent_conversation_messages')->where('conversation_id', $main)->where('role', 'user')->pluck('content')->implode("\n"))
            ->toContain("[note] connector:\n[presence] Gudule is online.")->not->toContain('owner)')
            ->and(Livewire::test(Chat::class)->get('transcript'))->toContain(['role' => 'note', 'content' => '[presence] Gudule is online.']);
    });

    test('the connector\'s context of a message is a note after the owner\'s words, shown apart', function () {
        [$avatar, $token] = connectedAvatar();
        PersonalAssistant::fake(fn (string $prompt): string => 'OK');
        onTheWebChat($avatar);

        Livewire::test(Chat::class)->fillForm(['message' => 'Salut'])->call('send');
        postInWorld($avatar, $token, ['sender' => ['handler' => true], 'text' => 'Tu la vois ?', 'context' => '[inventory] Gudule just gave you a picture.'])->assertOk();

        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => str_ends_with($prompt->prompt, "Tu la vois ?\n\n[note] connector:\n[inventory] Gudule just gave you a picture."));
        expect(collect(Livewire::test(Chat::class)->get('transcript'))->where('role', '!=', 'assistant')->values()->all())->toBe([
            ['role' => 'user', 'content' => 'Salut'],
            ['role' => 'user', 'content' => "[im] Gudule Lapointe (11111111-2222-3333-4444-555555555555, owner):\nTu la vois ?"],
            ['role' => 'note', 'content' => '[inventory] Gudule just gave you a picture.'],
        ]);
    });

    test('in the main thread, the model knows each message\'s channel', function () {
        [$avatar, $token] = connectedAvatar();
        PersonalAssistant::fake(fn (string $prompt): string => 'OK');
        onTheWebChat($avatar);

        Livewire::test(Chat::class)->fillForm(['message' => 'Salut'])->call('send');

        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains((string) $prompt->agent->instructions(), 'your main thread')
            && str_contains((string) $prompt->agent->instructions(), '[talk]'));
    });
});

describe('the history the model gets', function () {
    test('keeps a short record of the tools a past turn used, and of the pages it read, before its reply', function () {
        $id = app(ConversationStore::class)->storeConversation(null, null, 'Test');
        $row = fn (string $role, string $content, array $steps = []): array => [
            'id' => (string) str()->uuid(), 'conversation_id' => $id, 'agent' => PersonalAssistant::class, 'role' => $role,
            'content' => $content, 'attachments' => '[]', 'steps' => json_encode($steps), 'usage' => '[]', 'meta' => '[]',
            'status' => 'completed', 'created_at' => now(), 'updated_at' => now(),
        ];
        DB::table('agent_conversation_messages')->insert($row('user', 'Lis HN et note-le'));
        DB::table('agent_conversation_messages')->insert($row('assistant', 'Fait.', [[
            'content' => 'Fait.', 'reasoning' => '', 'replay_blocks' => [],
            'tool_calls' => [['id' => 'call_1', 'name' => 'create_memory', 'arguments' => ['name' => 'HN'], 'result' => 'Saved.']],
            'provider_tool_calls' => [['id' => 'srv_1', 'type' => 'server_tool_use', 'data' => ['name' => 'web_fetch', 'input' => ['url' => 'https://news.ycombinator.com/']]]],
        ]]));

        $reply = collect(app(ConversationStore::class)->getLatestConversationMessages($id, 10))
            ->first(fn ($message): bool => $message instanceof AssistantMessage);

        expect($reply->content)->toContain('create_memory', 'web_fetch', 'https://news.ycombinator.com/')
            ->toStartWith('⟦tools used')->toEndWith('Fait.');
    });
});

test('a web chat answer that ended with thinking only shows a line, never an empty bubble', function () {
    [$avatar] = connectedAvatar();
    PersonalAssistant::fake(fn (string $prompt): string => '');
    onTheWebChat($avatar);

    $chat = Livewire::test(Chat::class)->fillForm(['message' => 'Un brouillon ?'])->call('send')->call('onStreamEnd', ['reason' => 'length']);

    expect(collect($chat->get('transcript'))->last())->toMatchArray(['role' => 'assistant', 'content' => __('chat.answer_empty')]);
});
