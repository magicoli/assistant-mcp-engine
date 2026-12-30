<?php

namespace Magicoli\AssistantMcpEngine\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A task an assistant hands to itself to run in the background (a build, a long search): it runs on the
 * queue with its own model and step budget, talks to the person who asked through its tools, and its
 * report goes back to the conversation it came from.
 *
 * @property array{name?: string, id?: ?string, channel?: string, key?: ?string}|null $requester
 */
class AssistantTask extends Model
{
    public const QUEUED = 'queued';

    public const RUNNING = 'running';

    public const DONE = 'done';

    public const FAILED = 'failed';

    public const CANCELLED = 'cancelled';

    protected $fillable = ['assistant_id', 'assistant_avatar_id', 'requester', 'holder_type', 'holder_id', 'brief', 'kind', 'model', 'status',
        'report', 'conversation_id', 'started_at', 'finished_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['requester' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function assistant(): BelongsTo
    {
        return $this->belongsTo(Assistant::class);
    }

    public function avatar(): BelongsTo
    {
        return $this->belongsTo(AssistantAvatar::class, 'assistant_avatar_id');
    }

    public function holder(): MorphTo
    {
        return $this->morphTo();
    }

    /** Queued or running. */
    /**
     * Its end makes the avatar answer by itself, where the task was asked: an in-world requester, on an avatar
     * whose connector takes pushed lines (see RunInWorldTurn), instead of a report kept for the next turn.
     */
    public function answersByItself(): bool
    {
        return $this->avatar !== null
            && filled($this->requester['key'] ?? null)
            && in_array($this->requester['channel'] ?? null, ['im', 'local', 'group'], true)
            && AssistantInWorldTurn::query()->where('created_at', '>=', now()->subDays(7))
                ->whereHas('conversation', fn (Builder $query) => $query->where('assistant_avatar_id', $this->assistant_avatar_id))
                ->exists();
    }

    /**
     * Domains of the links given where the task was asked, and by the owner on any channel when they asked.
     *
     * @return list<string>
     */
    public function webFetchDomains(): array
    {
        $owner = ($this->requester['handler'] ?? false) ? $this->assistant->owner : null;
        $chat = $owner ? AssistantChat::between($owner, $this->assistant) : null;

        return array_values(array_unique([...($this->holder?->web_fetch_domains ?? []), ...($chat?->web_fetch_domains ?? [])]));
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', [self::QUEUED, self::RUNNING]);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [self::QUEUED, self::RUNNING], true);
    }
}
