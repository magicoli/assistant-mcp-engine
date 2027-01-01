<?php

use Laravel\Ai\Models\ConversationMessage;
use Magicoli\AssistantMcpEngine\Ai\Agents\PersonalAssistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;
use Magicoli\AssistantMcpEngine\Models\AssistantChat;

test('a summary carried over from another harness starts the main thread, after the messages already there', function () {
    [, $assistant] = assistantWithOwner();
    $chat = AssistantChat::between($assistant->owner, $assistant);
    PersonalAssistant::fake(['Hi.']);
    $agent = (new PersonalAssistant($assistant->owner, $assistant))->forParticipant($chat);
    $agent->prompt('Hello');
    $chat->adopt($agent->currentConversation());
    $file = tempnam(sys_get_temp_dir(), 'summary');
    file_put_contents($file, "## Objective\n- Build the carbet.\n");

    $this->artisan('assistant:conversation-summary', ['assistant' => $assistant->slug, '--file' => $file])->assertSuccessful();

    expect($chat->refresh()->summary)->toBe("## Objective\n- Build the carbet.")
        ->and($chat->summarized_until)->toBe(ConversationMessage::max('id'));

    $this->artisan('assistant:conversation-summary', ['assistant' => $assistant->slug, '--file' => $file])->assertFailed();
    $this->artisan('assistant:conversation-summary', ['assistant' => $assistant->slug, '--show' => true])->expectsOutputToContain('Build the carbet')->assertSuccessful();
});

test("an avatar's conversation of a key gets its own summary", function () {
    [, $assistant] = assistantWithOwner();
    $avatar = AssistantAvatar::factory()->for($assistant)->create();
    $file = tempnam(sys_get_temp_dir(), 'summary');
    file_put_contents($file, 'Local chat so far.');

    $this->artisan('assistant:conversation-summary', ['assistant' => $assistant->slug, '--avatar' => $avatar->id, '--key' => 'local', '--file' => $file])->assertSuccessful();

    expect($avatar->conversations()->firstWhere('key', 'local')->summary)->toBe('Local chat so far.');
});

test('the messages carried over after the summary are kept as they were, in order, and sent after it', function () {
    [, $assistant] = assistantWithOwner();
    $summary = tempnam(sys_get_temp_dir(), 'summary');
    file_put_contents($summary, "## Objective\n- The orientation table.");
    $messages = tempnam(sys_get_temp_dir(), 'messages');
    file_put_contents($messages, implode("\n", [
        json_encode(['role' => 'user', 'content' => 'Tu peux baisser la plaque de 5 cm ?', 'at' => '2026-12-31 10:00:00']),
        json_encode(['role' => 'assistant', 'content' => 'Fait : la plaque est 5 cm plus bas.']),
        '',
        json_encode(['role' => 'user', 'content' => 'Parfait, merci.']),
        ...array_map(fn (int $n): string => json_encode(['role' => $n % 2 ? 'assistant' : 'user', 'content' => "Ligne $n"]), range(1, 40)),
    ]));

    $this->artisan('assistant:conversation-summary', ['assistant' => $assistant->slug, '--file' => $summary, '--messages' => $messages])
        ->expectsOutputToContain('43 messages')
        ->assertSuccessful();

    $chat = AssistantChat::between($assistant->owner, $assistant)->refresh();
    $stored = ConversationMessage::where('conversation_id', $chat->mainConversationId())->orderBy('id')->get();

    expect($chat->summary)->toBe("## Objective\n- The orientation table.")
        ->and($stored->map(fn ($message): array => [$message->role, $message->content])->all())->toBe([
            ['user', 'Tu peux baisser la plaque de 5 cm ?'],
            ['assistant', 'Fait : la plaque est 5 cm plus bas.'],
            ['user', 'Parfait, merci.'],
            ...array_map(fn (int $n): array => [$n % 2 ? 'assistant' : 'user', "Ligne {$n}"], range(1, 40)),
        ])
        ->and((string) $stored->first()->created_at)->toBe('2026-12-31 10:00:00');

    $agent = (new PersonalAssistant($assistant->owner, $assistant))
        ->continue($chat->mainConversationId(), as: $chat)
        ->inMainThread($chat->summary, $chat->summarized_until);

    expect(collect($agent->messages())->map(fn ($message): string => $message->content)->all())
        ->toBe(['Tu peux baisser la plaque de 5 cm ?', 'Fait : la plaque est 5 cm plus bas.', 'Parfait, merci.', ...array_map(fn (int $n): string => "Ligne {$n}", range(1, 40))]);
});

test('carried-over messages go after the ones already there, and a bad line changes nothing', function () {
    [, $assistant] = assistantWithOwner();
    $avatar = AssistantAvatar::factory()->for($assistant)->create();
    $summary = tempnam(sys_get_temp_dir(), 'summary');
    file_put_contents($summary, 'Local chat so far.');
    $bad = tempnam(sys_get_temp_dir(), 'messages');
    file_put_contents($bad, json_encode(['role' => 'user', 'content' => 'Bonjour']).PHP_EOL.json_encode(['role' => 'tool', 'content' => 'x']));

    $this->artisan('assistant:conversation-summary', ['assistant' => $assistant->slug, '--avatar' => $avatar->id, '--key' => 'local', '--file' => $summary, '--messages' => $bad])
        ->assertFailed();

    expect(ConversationMessage::count())->toBe(0)
        ->and($avatar->conversations()->firstWhere('key', 'local')?->summary)->toBeNull();
});
