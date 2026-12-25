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
