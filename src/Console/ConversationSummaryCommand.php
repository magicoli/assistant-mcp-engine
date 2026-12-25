<?php

namespace Magicoli\AssistantMcpEngine\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatarConversation;
use Magicoli\AssistantMcpEngine\Models\AssistantChat;

/**
 * Sets the summary a conversation starts from, read from standard input: the owner's main thread, or an
 * avatar's conversation of a key (local chat, a visitor's IM). The messages already there count as
 * summarised; the conversation goes on after them. Carries a conversation over from another harness.
 */
class ConversationSummaryCommand extends Command
{
    protected $signature = 'assistant:conversation-summary
        {assistant : Slug of the assistant}
        {--avatar= : Avatar id, for one of its conversations instead of the main thread}
        {--key= : Conversation key of the avatar, local for example}
        {--file= : Read the summary from this file instead of standard input}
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

        $holder->update(['summary' => $summary, 'summarized_until' => $this->lastMessageId($holder)]);
        $this->components->info('Summary set ('.strlen($summary).' characters).');

        return self::SUCCESS;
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
