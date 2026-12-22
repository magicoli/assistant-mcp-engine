<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\ConversationStore;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\Messages\UserMessage;
use Magicoli\AssistantMcpEngine\Ai\Tools\McpServerTool;

describe('the history sent with a turn', function () {
    test('a stored tool result too large for the model is replaced, the rest is kept', function (string $status) {
        $store = app(ConversationStore::class);
        $conversation = $store->storeConversation(null, null, 'Talk');
        $store->storeUserMessage($conversation, null, null, 'agent', new UserMessage('Launch the wishes.'));
        $huge = str_repeat('A', McpServerTool::MAX_RESULT_CHARACTERS + 1);
        DB::table('agent_conversation_messages')->insert([
            'id' => (string) Str::uuid7(), 'conversation_id' => $conversation, 'agent' => 'agent', 'role' => 'assistant',
            'content' => '', 'attachments' => '[]', 'usage' => '[]', 'meta' => '[]', 'status' => $status,
            'steps' => json_encode([['content' => '', 'reasoning' => '', 'replay_blocks' => [], 'provider_tool_calls' => [], 'tool_calls' => [
                ['id' => 'call-1', 'name' => 'texture_download', 'arguments' => [], 'result_id' => 'call-1', 'result' => $huge, 'failed' => false],
                ['id' => 'call-2', 'name' => 'get_card', 'arguments' => [], 'result_id' => 'call-2', 'result' => 'Card 359', 'failed' => false],
            ]]]),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $results = $store->getLatestConversationMessages($conversation, 10)
            ->filter(fn (mixed $message): bool => $message instanceof ToolResultMessage)
            ->flatMap(fn (ToolResultMessage $message) => $message->toolResults)
            ->mapWithKeys(fn ($result): array => [$result->name => $result->text()]);

        expect($results['texture_download'])->toBe(McpServerTool::tooLarge(mb_strlen($huge)))
            ->and($results['get_card'])->toBe('Card 359');
    })->with(['failed', 'completed']);
});
