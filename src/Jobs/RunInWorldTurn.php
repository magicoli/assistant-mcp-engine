<?php

namespace Magicoli\AssistantMcpEngine\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Support\Str;
use Magicoli\AssistantMcpEngine\Ai\InWorld\InWorldMessage;
use Magicoli\AssistantMcpEngine\Ai\InWorld\InWorldTurn;
use Magicoli\AssistantMcpEngine\Ai\InWorld\SystemNote;
use Magicoli\AssistantMcpEngine\Ai\InWorld\TurnBeat;
use Magicoli\AssistantMcpEngine\Ai\InWorld\TurnOutput;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatarConversation;
use Magicoli\AssistantMcpEngine\Models\AssistantInWorldTurn;
use Throwable;

/**
 * Answers a queued in-world message (delivery "push"), as long as the work takes: the turn holds its
 * conversation (claim, kept alive by each step and tool), answers every message held for it, then the ones
 * held while it ran, and pushes its lines back to the connector (see TurnOutput). A message whose
 * conversation is busy is held, and the turn holding it answers it as soon as it ends. Runs on its own
 * queue ('in_world.queued'), whose worker allows 'timeout' and whose retry_after is longer still: a worker
 * that died has its job run once more, which goes on from what the first one did (see InFlight).
 */
class RunInWorldTurn implements ShouldQueue
{
    use Queueable;

    /** Messages answered together, at most. */
    public const MAX_HELD = 20;

    public int $tries = 2;

    public int $timeout;

    public function __construct(public string $turnId)
    {
        $this->timeout = (int) config('assistant-mcp-engine.in_world.queued.timeout', 3600);
        $this->onConnection(config('assistant-mcp-engine.in_world.queued.connection'));
        $this->onQueue(config('assistant-mcp-engine.in_world.queued.queue', 'in-world'));
    }

    /**
     * Takes a message for the queue: its turn, and the job that answers it. The same connector id sent again
     * gets the same turn and starts nothing.
     *
     * @return array{status: string, turn: string}
     */
    public static function accept(InWorldMessage $message, ?string $messageId): array
    {
        $conversation = $message->avatar->conversations()->firstOrCreate(['key' => $message->key]);
        $values = ['message' => $message->toPayload(), 'status' => AssistantInWorldTurn::QUEUED];
        $turn = filled($messageId)
            ? AssistantInWorldTurn::query()->createOrFirst(['assistant_avatar_conversation_id' => $conversation->getKey(), 'message_id' => $messageId], $values)
            : AssistantInWorldTurn::create(['assistant_avatar_conversation_id' => $conversation->getKey(), ...$values]);

        if ($turn->wasRecentlyCreated) {
            self::dispatch($turn->getKey());
        }

        return ['status' => 'queued', 'turn' => $turn->getKey()];
    }

    public function handle(InWorldTurn $runner): void
    {
        $turn = AssistantInWorldTurn::find($this->turnId);

        if (! $turn || in_array($turn->status, [AssistantInWorldTurn::DONE, AssistantInWorldTurn::FAILED], true)) {
            return;
        }

        // Held before the claim: a turn that ends meanwhile sees it, or this job gets the conversation.
        if ($turn->status === AssistantInWorldTurn::QUEUED) {
            $turn->update(['status' => AssistantInWorldTurn::HELD]);
        }

        $conversation = $turn->conversation;
        $owner = (string) Str::ulid();

        // One avatar never takes every worker: past 'per_avatar' turns at once, its message waits for one of them.
        if ($this->avatarBusy($conversation)) {
            return;
        }

        try {
            $this->run($runner, $conversation, $owner);
        } finally {
            $this->wakeAvatar($conversation);
        }
    }

    private function run(InWorldTurn $runner, AssistantAvatarConversation $conversation, string $owner): void
    {
        while ($conversation->claim($owner)) {
            $this->finishAnswered($conversation);
            $batch = $conversation->turns()
                ->whereIn('status', [AssistantInWorldTurn::HELD, AssistantInWorldTurn::RUNNING])
                ->orderBy('created_at')->orderBy('id')->limit(self::MAX_HELD)->get();

            if ($batch->isNotEmpty()) {
                $this->answer($runner, $conversation, $batch, $owner);
            }

            $conversation->releaseClaim($owner);

            if ($batch->isEmpty() && ! $conversation->turns()->where('status', AssistantInWorldTurn::HELD)->exists()) {
                return;
            }
        }
    }

    /** The avatar runs 'in_world.queued.per_avatar' turns already, in its other conversations. */
    private function avatarBusy(AssistantAvatarConversation $conversation): bool
    {
        $others = AssistantAvatarConversation::query()
            ->where('assistant_avatar_id', $conversation->assistant_avatar_id)
            ->whereKeyNot($conversation->getKey())
            ->whereNotNull('turn_owner')
            ->where('turn_beat_at', '>=', now()->subSeconds((int) config('assistant-mcp-engine.in_world.queued.stale_after', 600)))
            ->count();

        return $others >= max(1, (int) config('assistant-mcp-engine.in_world.queued.per_avatar', 2));
    }

    /** A turn of the avatar ended: its messages waiting in conversations no turn holds get their job. */
    private function wakeAvatar(AssistantAvatarConversation $conversation): void
    {
        AssistantInWorldTurn::query()
            ->where('status', AssistantInWorldTurn::HELD)
            ->whereHas('conversation', fn ($query) => $query->where('assistant_avatar_id', $conversation->assistant_avatar_id)
                ->whereKeyNot($conversation->getKey())->whereNull('turn_owner'))
            ->get()
            ->unique('assistant_avatar_conversation_id')
            ->each(fn (AssistantInWorldTurn $held) => self::dispatch($held->getKey()));
    }

    /** Messages whose reply is written but whose turn ended before it went out: it goes, with no new turn. */
    private function finishAnswered(AssistantAvatarConversation $conversation): void
    {
        $conversation->turns()->where('status', AssistantInWorldTurn::RUNNING)->get()
            ->filter(fn (AssistantInWorldTurn $turn): bool => collect($turn->outputs ?? [])->contains('type', 'reply'))
            ->each(function (AssistantInWorldTurn $answering) use ($conversation): void {
                TurnOutput::deliver($answering);
                $conversation->turns()->where('answered_by', $answering->getKey())->update(['status' => AssistantInWorldTurn::DONE]);
            });
    }

    /** @param  Collection<int, AssistantInWorldTurn>  $batch  oldest first: the last one is answered, the others with it */
    private function answer(InWorldTurn $runner, AssistantAvatarConversation $conversation, Collection $batch, string $owner): void
    {
        $last = $batch->last();
        AssistantInWorldTurn::whereKey($batch->modelKeys())->update(['status' => AssistantInWorldTurn::RUNNING, 'answered_by' => $last->getKey()]);
        $message = $last->inWorldMessage();
        $earlier = $batch->slice(0, -1)->map(fn (AssistantInWorldTurn $turn): string => $turn->inWorldMessage()->prompt())->values()->all();
        app()->instance(TurnBeat::class, new TurnBeat($conversation, $owner));

        try {
            $result = $runner->handleQueued($conversation, $message, $earlier, $last);
        } catch (Throwable $exception) {
            report($exception);
            $result = ['reply' => self::excuse($last), 'status' => 'failed', 'error' => Str::limit($exception->getMessage(), 500)];
        } finally {
            app()->forgetInstance(TurnBeat::class);
        }

        // A failed turn's reply is PamCP's excuse, not the model's words: marked as such, and noted in the thread.
        $failed = $result['status'] === 'failed';
        TurnOutput::add($last, array_filter(['type' => 'reply', 'reply' => $result['reply'], 'status' => $failed ? 'failed' : 'ok',
            'error' => $failed ? ($result['error'] ?? null) : null, 'system' => $failed ?: null,
            'subtask' => ! $failed && ($result['subtask'] ?? false) ? true : null], fn (mixed $value): bool => $value !== null), self::messageIds($batch));

        if ($failed) {
            SystemNote::record($last, $result['reply']);
        }
        AssistantInWorldTurn::whereKey($batch->modelKeys())->update(['status' => $result['status'] === 'failed' ? AssistantInWorldTurn::FAILED : AssistantInWorldTurn::DONE]);
    }

    /** The job ran out of its emergency time or of tries: the messages it answered get an excuse. */
    public function failed(?Throwable $exception): void
    {
        $turn = AssistantInWorldTurn::find($this->turnId);
        $answering = $turn ? (AssistantInWorldTurn::find($turn->answered_by ?? $turn->getKey()) ?? $turn) : null;

        if (! $answering || in_array($answering->status, [AssistantInWorldTurn::DONE, AssistantInWorldTurn::FAILED], true)) {
            return;
        }

        $batch = AssistantInWorldTurn::where('answered_by', $answering->getKey())->get()->push($answering)->unique('id');

        if (! collect($answering->outputs ?? [])->contains('type', 'reply')) {
            $excuse = self::excuse($answering, $exception);
            TurnOutput::add($answering, ['type' => 'reply', 'reply' => $excuse, 'status' => 'failed', 'system' => true,
                'error' => Str::limit($exception?->getMessage() ?? 'The turn stopped.', 500)], self::messageIds($batch));
            SystemNote::record($answering, $excuse);
        } else {
            TurnOutput::deliver($answering);
        }

        AssistantInWorldTurn::whereKey($batch->modelKeys())->update(['status' => AssistantInWorldTurn::FAILED]);
    }

    private static function excuse(AssistantInWorldTurn $turn, ?Throwable $exception = null): string
    {
        $handler = (bool) ($turn->message['handler'] ?? false);
        $locale = $handler ? $turn->conversation?->avatar?->assistant?->owner?->locale : null;

        // Past its emergency stop, twice: it says plainly that the job was too long, and how to go on.
        if ($exception instanceof TimeoutExceededException || $exception instanceof MaxAttemptsExceededException) {
            return __($handler ? 'avatars.in_world.too_long' : 'avatars.in_world.too_long_visitor', locale: $locale);
        }

        return __('avatars.in_world.failed', locale: $locale);
    }

    /** @param  Collection<int, AssistantInWorldTurn>  $batch */
    private static function messageIds(Collection $batch): array
    {
        return $batch->pluck('message_id')->filter()->values()->all();
    }
}
