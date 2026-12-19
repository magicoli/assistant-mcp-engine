<?php

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Magicoli\AssistantMcpEngine\Ai\Agents\PersonalAssistant;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantChat;
use Magicoli\AssistantMcpEngine\Support\InstructionsBuilder;
use Magicoli\AssistantMcpEngine\Tests\Fixtures\User;

/** A fake Anthropic answer, with the cache counts Anthropic reports beside the uncached input. */
function anthropicReply(string $text = 'Done.'): array
{
    return [
        'id' => 'msg_test', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-sonnet-5-5',
        'content' => [['type' => 'text', 'text' => $text]],
        'stop_reason' => 'end_turn',
        'usage' => ['input_tokens' => 40, 'output_tokens' => 12, 'cache_read_input_tokens' => 9000, 'cache_creation_input_tokens' => 700],
    ];
}

/** Stores $count alternating person/assistant records in a conversation of this chat, oldest first. */
function storedConversation(AssistantChat $chat, int $count, bool $startWithAssistant = false): string
{
    $conversationId = (string) Str::uuid7();
    $start = now()->subDay();

    foreach (range(0, $count - 1) as $i) {
        $role = ($i % 2 === 0) !== $startWithAssistant ? 'user' : 'assistant';

        DB::table('agent_conversation_messages')->insert([
            'id' => (string) Str::uuid7($start->copy()->addMinutes($i)),
            'conversation_id' => $conversationId,
            'participant_type' => $chat->getMorphClass(),
            'participant_id' => $chat->getKey(),
            'agent' => PersonalAssistant::class,
            'role' => $role,
            'content' => "{$role} {$i}",
            'attachments' => '[]', 'usage' => '[]', 'meta' => '[]', 'status' => 'completed',
            'steps' => json_encode($role === 'assistant' ? [['content' => "{$role} {$i}"]] : []),
            'created_at' => $start->copy()->addMinutes($i), 'updated_at' => $start->copy()->addMinutes($i),
        ]);
    }

    return $conversationId;
}

beforeEach(function () {
    config(['ai.providers.anthropic.key' => 'test-key']);
    $this->user = User::factory()->create();
    $this->assistant = Assistant::factory()->create();
    $this->chat = AssistantChat::between($this->user, $this->assistant);
});

describe('prompt caching', function () {
    test('an Anthropic request caches the tools, the instructions and the conversation so far', function () {
        Http::fake(['api.anthropic.com/*' => Http::response(anthropicReply())]);

        (new PersonalAssistant($this->user, $this->assistant))->forUser($this->chat)
            ->prompt('Hello', provider: ['anthropic' => 'claude-sonnet-5-5']);

        $body = Http::recorded()->first()[0]->data();

        $hour = ['type' => 'ephemeral', 'ttl' => '1h'];

        expect($body['cache_control'])->toBe($hour)
            ->and(last($body['system'])['cache_control'])->toBe($hour)
            ->and(last($body['tools'])['cache_control'])->toBe($hour);
    });

    test('the stored reply keeps the cache read and write counts', function () {
        Http::fake(['api.anthropic.com/*' => Http::response(anthropicReply())]);

        (new PersonalAssistant($this->user, $this->assistant))->forUser($this->chat)
            ->prompt('Hello', provider: ['anthropic' => 'claude-sonnet-5-5']);

        $usage = json_decode(DB::table('agent_conversation_messages')->where('role', 'assistant')->value('usage'), true);

        expect($usage)->toMatchArray(['input_tokens' => 9740, 'output_tokens' => 12, 'cache_read_input_tokens' => 9000, 'cache_write_input_tokens' => 700]);
    });

    test('the instructions stay the same within the hour, so their cache holds between replies', function () {
        Carbon::setTestNow('2026-12-16 21:05:00');
        $first = InstructionsBuilder::build($this->assistant, $this->user);
        Carbon::setTestNow('2026-12-16 21:47:00');
        $later = InstructionsBuilder::build($this->assistant, $this->user);
        Carbon::setTestNow('2026-12-16 22:01:00');
        $nextHour = InstructionsBuilder::build($this->assistant, $this->user);
        Carbon::setTestNow();

        expect($later)->toBe($first)
            ->and($nextHour)->not->toBe($first)
            ->and($first)->toContain('16 December 2026');
    });
});

describe('the history sent', function () {
    test('a short conversation goes whole', function () {
        $id = storedConversation($this->chat, 6);

        $sent = (new PersonalAssistant($this->user, $this->assistant))->continue($id, as: $this->chat)->messages();

        expect(collect($sent)->pluck('content')->all())->toBe(['user 0', 'assistant 1', 'user 2', 'assistant 3', 'user 4', 'assistant 5']);
    });

    test('a long one sends at least what laravel/ai sends, and keeps its start for several replies', function () {
        $agent = fn (string $id) => collect((new PersonalAssistant($this->user, $this->assistant))->continue($id, as: $this->chat)->messages());

        $long = $agent(storedConversation($this->chat, 314));
        $twoMore = $agent(storedConversation($this->chat, 316));

        expect(PersonalAssistant::HISTORY_MIN)->toBe(100)
            ->and($long->count())->toBeGreaterThanOrEqual(PersonalAssistant::HISTORY_MIN)
            ->toBeLessThan(PersonalAssistant::HISTORY_MIN + PersonalAssistant::HISTORY_STEP)
            ->and($long->last()->content)->toBe('assistant 313')
            ->and($twoMore->first()->content)->toBe($long->first()->content);
    });

    test('the part sent always starts with a message of the person', function () {
        $sent = collect((new PersonalAssistant($this->user, $this->assistant))
            ->continue(storedConversation($this->chat, 301, startWithAssistant: true), as: $this->chat)->messages());

        expect($sent->first()->role->value)->toBe('user');
    });
});
