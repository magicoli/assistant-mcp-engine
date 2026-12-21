<?php

use Illuminate\Support\Facades\Log;
use Laravel\Ai\Responses\Data\ToolCall;
use Magicoli\AssistantMcpEngine\Ai\Agents\PersonalAssistant;
use Magicoli\AssistantMcpEngine\Support\InstructionsBuilder;
use Magicoli\AssistantMcpEngine\Tests\Fixtures\User;

/** Runs one turn of an assistant on the fake model, which answers with these responses in turn. */
function turnAnswering(array $responses): void
{
    [$owner, $assistant] = assistantWithOwner();
    PersonalAssistant::fake($responses);

    (new PersonalAssistant($owner, $assistant))->prompt('Pour Instagram, toujours une image carrée.');
}

describe('a claim to have noted something', function () {
    test('with no memory saved in the turn, is logged', function () {
        Log::spy();

        turnAnswering(['C\'est noté pour Instagram.']);

        Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'without saving a memory'))->once();
    });

    test('with a memory saved in the turn, is not', function () {
        Log::spy();

        turnAnswering([
            new ToolCall('call_1', 'create_memory', ['category' => 'projects', 'name' => 'Instagram', 'description' => 'Image format', 'content' => 'Always square.']),
            'C\'est noté pour Instagram.',
        ]);
        turnAnswering(['Voici trois idées de posts.']);

        Log::shouldNotHaveReceived('warning');
    });

    test('is never made without a save, and a remark on how to work is saved on its own', function () {
        $instructions = InstructionsBuilder::build(null, User::factory()->create());

        expect($instructions)->toContain('Never say you noted', 'say plainly that you did not', 'a remark on how you should work');
    });
});
