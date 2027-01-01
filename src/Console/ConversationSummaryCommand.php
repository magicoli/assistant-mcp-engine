<?php

namespace Magicoli\AssistantMcpEngine\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\ConversationStore;
use Laravel\Ai\Enums\MessageStatus;
use Laravel\Ai\Models\Conversation;
use Magicoli\AssistantMcpEngine\Ai\Agents\PersonalAssistant;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatarConversation;
use Magicoli\AssistantMcpEngine\Models\AssistantChat;

/**
 * Sets the summary a conversation starts from, read from standard input: the owner's main thread, or an
 * avatar's conversation of a key (local chat, a visitor's IM). The messages already there count as
 * summarised; the conversation goes on after them. With --messages, the messages that followed the summary
 * in the other harness come after it, as they were. Carries a conversation over from another harness.
 */
class ConversationSummaryCommand extends Command
{
    protected $signature = 'assistant:conversation-summary
        {assistant : Slug of the assistant}
        {--avatar= : Avatar id, for one of its conversations instead of the main thread}
        {--key= : Conversation key of the avatar, local for example}
        {--file= : Read the summary from this file instead of standard input}
        {--messages= : JSON lines file of the messages that follow the summary: {"role": "user"|"assistant", "content": "...", "at": "optional date"}}
        {--show : Print the current summary and change nothing}
        {--force : Replace a summary already there}';

    protected $description = "Set the summary a conversation of an assistant starts from (from a file or standard input)";

    public function handle(): int
    {
        $assistant = Assistant::firstWhere('slug', $this->argument('assistant'));

        if (! $assistant?->owner) {
            $this->components->error('No such assistant, or it has no owner.');

            return self::FAILURE;
        }

        $holder = $this->holder($assistant);

        if (! $holder) {
            $this->components->error('No such avatar of this assistant, or no --key.');

            return self::FAILURE;
        }

        if ($this->option('show')) {
            $this->line((string) $holder->summary);

            return self::SUCCESS;
        }

        if (filled($holder->summary) && ! $this->option('force')) {
            $this->components->error('A summary is already there ('.strlen($holder->summary).' characters): --force replaces it.');

            return self::FAILURE;
        }

        $summary = trim((string) ($this->option('file') ? @file_get_contents($this->option('file')) : stream_get_contents(STDIN)));

        if ($summary === '') {
            $this->components->error('No summary given.');

            return self::FAILURE;
        }

        $messages = $this->option('messages') ? $this->readMessages((string) $this->option('messages')) : [];

        if ($messages === null) {
            return self::FAILURE;
        }

        DB::transaction(function () use ($holder, $summary, $messages): void {
            $holder->update(['summary' => $summary, 'summarized_until' => $this->lastMessageId($holder)]);
            $this->carryOver($holder, $messages);
        });

        $this->components->info('Summary set ('.strlen($summary).' characters)'.($messages ? ', then '.count($messages).' messages.' : '.'));

        return self::SUCCESS;
    }

    /**
     * The messages of a JSON lines file, or null (with the reason shown) when one line is not a message.
     *
     * @return list<array{role: string, content: string, at: ?string}>|null
     */
    private function readMessages(string $file): ?array
    {
        $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        if ($lines === false) {
            $this->components->error("Cannot read {$file}.");

            return null;
        }

        $messages = [];

        foreach ($lines as $number => $line) {
            $message = json_decode($line, true);

            if (! is_array($message) || ! in_array($message['role'] ?? null, ['user', 'assistant'], true) || ! is_string($message['content'] ?? null) || trim($message['content']) === '') {
                $this->components->error('Line '.($number + 1).' is not a user or assistant message with a content: nothing changed.');

                return null;
            }

            $messages[] = ['role' => $message['role'], 'content' => $message['content'], 'at' => $message['at'] ?? null];
        }

        return $messages;
    }

    /**
     * Stores the messages after the summary, in the holder's conversation (started for it when it has none).
     *
     * @param  list<array{role: string, content: string, at: ?string}>  $messages
     */
    private function carryOver(Model $holder, array $messages): void
    {
        if ($messages === []) {
            return;
        }

        $conversation = $holder instanceof AssistantAvatarConversation ? $holder->conversation_id : $holder->mainConversationId();
        $type = Conversation::participantType($holder);
        $key = Conversation::participantKey($holder);

        if (! $conversation) {
            $conversation = app(ConversationStore::class)->storeConversation($type, $key, 'Carried over');
            $holder instanceof AssistantAvatarConversation ? $holder->update(['conversation_id' => $conversation]) : $holder->adopt($conversation);
        }

        // One millisecond apart, so the ids (uuid7, the order they are read in) keep the file's order.
        $stamp = now();

        foreach ($messages as $index => $message) {
            $at = $message['at'] ? Carbon::parse($message['at']) : now();

            DB::table(config('ai.conversations.tables.messages', 'agent_conversation_messages'))->insert([
                'id' => (string) Str::uuid7($stamp->copy()->addMilliseconds($index)),
                'conversation_id' => $conversation,
                'participant_type' => $type,
                'participant_id' => $key,
                'agent' => PersonalAssistant::class,
                'role' => $message['role'],
                'content' => $message['content'],
                'attachments' => '[]',
                // An assistant turn is read back from its steps (laravel/ai's DatabaseConversationStore).
                'steps' => $message['role'] === 'assistant'
                    ? json_encode([['content' => $message['content'], 'tool_calls' => [], 'reasoning' => '', 'replay_blocks' => [], 'provider_tool_calls' => []]])
                    : '[]',
                'usage' => '[]',
                'meta' => '[]',
                'status' => MessageStatus::Completed,
                'created_at' => $at,
                'updated_at' => $at,
            ]);
        }
    }

    private function holder(Assistant $assistant): ?Model
    {
        if (! $this->option('avatar')) {
            return AssistantChat::between($assistant->owner, $assistant);
        }

        $avatar = $assistant->avatars()->find($this->option('avatar'));

        return $avatar && filled($this->option('key'))
            ? $avatar->conversations()->firstOrCreate(['key' => $this->option('key')])
            : null;
    }

    private function lastMessageId(Model $holder): ?string
    {
        $conversation = $holder instanceof AssistantAvatarConversation ? $holder->conversation_id : $holder->mainConversationId();

        return $conversation
            ? DB::table(config('ai.conversations.tables.messages', 'agent_conversation_messages'))->where('conversation_id', $conversation)->max('id')
            : null;
    }
}
