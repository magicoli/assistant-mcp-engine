<?php

namespace Magicoli\AssistantMcpEngine\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * One chat turn a chat app asked for, run on the queue (see RunChatTurn), and the events it streamed, numbered
 * from 1 so that a client reads them again from where it was.
 */
class AssistantChatRun extends Model
{
    public const ACTIVE = ['queued', 'running', 'stopping'];

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['id', 'assistant_chat_id', 'conversation_id', 'status', 'output', 'error'];

    public static function start(AssistantChat $chat, ?string $conversationId): self
    {
        return static::create(['id' => 'run_'.Str::lower((string) Str::ulid()), 'assistant_chat_id' => $chat->getKey(), 'conversation_id' => $conversationId, 'status' => 'queued']);
    }

    public function chat(): BelongsTo
    {
        return $this->belongsTo(AssistantChat::class, 'assistant_chat_id');
    }

    public function active(): bool
    {
        return in_array($this->status, self::ACTIVE, true);
    }

    /**
     * Adds an event; returns its number.
     *
     * @param  array<string, mixed>  $data
     */
    public function record(string $event, array $data = []): int
    {
        return DB::transaction(function () use ($event, $data): int {
            $seq = (int) DB::table('assistant_chat_run_events')->where('run_id', $this->getKey())->lockForUpdate()->max('seq') + 1;
            DB::table('assistant_chat_run_events')->insert([
                'run_id' => $this->getKey(), 'seq' => $seq, 'event' => $event,
                'data' => json_encode(['event' => $event, 'run_id' => $this->getKey(), 'seq' => $seq, 'timestamp' => time(), ...$data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'created_at' => now(),
            ]);

            return $seq;
        });
    }

    /**
     * The events after $after, in order.
     *
     * @return list<object{seq: int, event: string, data: string}>
     */
    public function eventsAfter(int $after): array
    {
        return DB::table('assistant_chat_run_events')->where('run_id', $this->getKey())->where('seq', '>', $after)->orderBy('seq')->get(['seq', 'event', 'data'])->all();
    }
}
