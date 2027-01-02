<?php

namespace Magicoli\AssistantMcpEngine\Jobs;

use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatarConversation;
use Magicoli\AssistantMcpEngine\Models\AssistantInWorldTurn;
use Magicoli\AssistantMcpEngine\Models\AssistantMemory;
use Magicoli\AssistantMcpEngine\Support\Ai\PersonTraces;

/**
 * Erases what every assistant keeps of someone met in-world: the memory of them with its revisions, their own
 * conversations, and their part of the shared ones (local chat, groups) with the answers they got. Not
 * touched: the notes the assistants write on their own, and the owner's own chats. A conversation whose turn
 * runs, or whose reply is not delivered yet, is done a little later.
 */
class ErasePerson implements ShouldQueue
{
    use Queueable;

    public int $tries = 0;

    public function __construct(public string $personId, public string $personName) {}

    public function retryUntil(): DateTimeInterface
    {
        return now()->addHours(12);
    }

    public function handle(): void
    {
        $id = strtolower($this->personId);

        AssistantMemory::query()->where('person_id', $id)->get()->each(function (AssistantMemory $memory): void {
            $memory->revisions()->delete();
            $memory->delete();
        });

        $traces = new PersonTraces($id, $this->personName);
        $done = AssistantAvatarConversation::query()->get()
            ->map(fn (AssistantAvatarConversation $conversation): bool => $this->erase($conversation, $traces))
            ->every(fn (bool $erased): bool => $erased);

        if (! $done) {
            $this->release(30);

            return;
        }

        // The connectors keep a few recent lines too.
        ShareIgnoredPeople::dispatch(['id' => $id, 'name' => $this->personName]);
    }

    /** False when the conversation is in use: it is done at the next try. */
    private function erase(AssistantAvatarConversation $conversation, PersonTraces $traces): bool
    {
        $owner = (string) Str::ulid();
        $lock = Cache::lock("assistant-avatar-conversation:{$conversation->getKey()}", 120);

        if (! $lock->get()) {
            return false;
        }

        try {
            if (! $conversation->claim($owner)) {
                return false;
            }

            if ($this->awaited($conversation)) {
                return false;
            }

            DB::transaction(fn () => str_contains(strtolower($conversation->key), strtolower($this->personId))
                ? $this->eraseOwn($conversation->refresh())
                : $this->eraseFromShared($conversation->refresh(), $traces));

            return true;
        } finally {
            $conversation->releaseClaim($owner);
            $lock->release();
            $this->wake($conversation);
        }
    }

    /** A message that came meanwhile found its conversation held, and waits for a job. */
    private function wake(AssistantAvatarConversation $conversation): void
    {
        $held = $conversation->turns()->where('status', AssistantInWorldTurn::HELD)->orderBy('created_at')->first();

        if ($held) {
            RunInWorldTurn::dispatch($held->getKey());
        }
    }

    /** One of its messages waits for its turn, or for its reply to reach the connector. */
    private function awaited(AssistantAvatarConversation $conversation): bool
    {
        return $conversation->turns()
            ->where(fn ($query) => $query->whereNotIn('status', [AssistantInWorldTurn::DONE, AssistantInWorldTurn::FAILED])
                ->orWhere('updated_at', '>', now()->subMinutes(10)))
            ->get()
            ->contains(fn (AssistantInWorldTurn $turn): bool => ! in_array($turn->status, [AssistantInWorldTurn::DONE, AssistantInWorldTurn::FAILED], true)
                || collect($turn->outputs ?? [])->contains('delivered', false));
    }

    private function eraseOwn(AssistantAvatarConversation $conversation): void
    {
        if ($conversation->conversation_id) {
            DB::table($this->messages())->where('conversation_id', $conversation->conversation_id)->delete();
            DB::table(config('ai.conversations.tables.conversations', 'agent_conversations'))->where('id', $conversation->conversation_id)->delete();
        }

        $conversation->turns()->delete();
        $conversation->delete();
    }

    private function eraseFromShared(AssistantAvatarConversation $conversation, PersonTraces $traces): void
    {
        $conversation->turns()->get()
            ->filter(fn (AssistantInWorldTurn $turn): bool => $traces->in(json_encode([$turn->message, $turn->outputs]) ?: ''))
            ->each(fn (AssistantInWorldTurn $turn) => $turn->delete());

        $pending = collect($conversation->pending ?? [])->map(fn (string $said): string => $traces->without($said))->filter()->values()->all();
        $conversation->update([
            'pending' => $pending ?: null,
            'in_flight' => $traces->in(json_encode($conversation->in_flight) ?: '') ? null : $conversation->in_flight,
            'summary' => $conversation->summary === null ? null : $traces->withoutSentences($conversation->summary),
        ]);

        if (! $conversation->conversation_id) {
            return;
        }

        $theirs = false;

        foreach (DB::table($this->messages())->where('conversation_id', $conversation->conversation_id)->orderBy('id')->get(['id', 'role', 'content', 'steps']) as $row) {
            $query = DB::table($this->messages())->where('id', $row->id);

            if ($row->role === 'user') {
                $left = $traces->without((string) $row->content);
                $theirs = $left === '';
                $theirs ? $query->delete() : ($left === $row->content ?: $query->update(['content' => $left]));
            } elseif ($theirs) {
                $query->delete();
            } elseif ($traces->in($row->content.$row->steps)) {
                $query->update(['content' => $traces->unnamed((string) $row->content), 'steps' => $traces->unnamed((string) $row->steps)]);
            }
        }
    }

    private function messages(): string
    {
        return config('ai.conversations.tables.messages', 'agent_conversation_messages');
    }
}
