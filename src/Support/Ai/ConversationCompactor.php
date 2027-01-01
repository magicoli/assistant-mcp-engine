<?php

namespace Magicoli\AssistantMcpEngine\Support\Ai;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Magicoli\AssistantMcpEngine\Ai\Agents\ConversationSummary;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Throwable;

/**
 * Keeps a long conversation within bounds: once its messages not summarised yet pass a threshold,
 * the older ones are summarised on the holder (its summary and summarized_until) and the latest stay
 * verbatim. Without an input limit, the threshold is 'compact_at' characters and 'keep' characters
 * stay; with one (in tokens, from the assistant's model row), the conversation may fill that limit
 * less 'reserve_tokens' for the instructions and tools, and 'keep_tokens' stay.
 */
class ConversationCompactor
{
    /**
     * @param  Model  $holder  carries the conversation's summary and summarized_until
     * @param  array<string, ?string>  $providers  provider => model, tried in order, with the assistant's own keys
     * @param  int|null  $inputLimit  tokens a turn may send, from the assistant's model row
     */
    public static function compact(Model $holder, ?string $conversationId, array $providers, ?Assistant $assistant = null, ?int $inputLimit = null): void
    {
        $rows = self::unsummarised($holder, $conversationId);
        [$compactAt, $keep] = self::bounds($inputLimit);

        if ($rows->sum(self::size(...)) <= $compactAt) {
            return;
        }

        // Newest first: keep rows up to $keep characters, then on to the user message that starts that turn.
        $kept = 0;
        $keepCount = 0;
        foreach ($rows as $index => $row) {
            $kept += self::size($row);
            $keepCount = $index + 1;

            if ($kept >= $keep && $row->role === 'user') {
                break;
            }
        }

        $older = $rows->slice($keepCount)->reverse()->values();

        if ($older->isEmpty()) {
            return;
        }

        $transcript = $older->map(function (object $row): string {
            $tools = collect(json_decode((string) $row->steps, true))->pluck('tool_calls')->flatten(1)->pluck('name')->filter()->unique()->implode(', ');

            return "{$row->role}: ".Str::limit((string) $row->content, 2000).($tools ? " [tools: {$tools}]" : '');
        })->implode("\n");

        try {
            $summary = (new ConversationSummary($assistant?->name))->prompt(
                trim(($holder->summary ? "Earlier summary:\n{$holder->summary}\n\nConversation since then:\n" : '').$transcript),
                provider: AssistantProviderKeys::apply($providers, $assistant),
                timeout: (int) config('assistant-mcp-engine.in_world.summary_timeout', 180),
            )->text;
        } catch (Throwable $exception) {
            Log::warning(class_basename($holder)." {$holder->getKey()}: conversation not summarised.", [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            return;
        }

        if (blank($summary)) {
            return;
        }

        $holder->update(['summary' => trim($summary), 'summarized_until' => $older->last()->id]);
    }

    /** The conversation has passed its threshold: compact() would summarise part of it. */
    public static function due(Model $holder, ?string $conversationId, ?int $inputLimit = null): bool
    {
        return self::unsummarised($holder, $conversationId)->sum(self::size(...)) > self::bounds($inputLimit)[0];
    }

    /**
     * [threshold, kept part], in characters.
     *
     * @return array{0: int, 1: int}
     */
    public static function bounds(?int $inputLimit): array
    {
        if (! $inputLimit) {
            return [(int) config('assistant-mcp-engine.in_world.compact_at', 240000), (int) config('assistant-mcp-engine.in_world.keep', 60000)];
        }

        $chars = (float) config('assistant-mcp-engine.in_world.chars_per_token', 4);
        $room = max(1, $inputLimit - (int) config('assistant-mcp-engine.in_world.reserve_tokens', 60000));
        $keep = min((int) config('assistant-mcp-engine.in_world.keep_tokens', 20000), intdiv($room, 2));

        return [(int) ($room * $chars), (int) ($keep * $chars)];
    }

    /**
     * The conversation's messages after its summary, newest first.
     *
     * @return Collection<int, object>
     */
    private static function unsummarised(Model $holder, ?string $conversationId): Collection
    {
        if (! $conversationId) {
            return collect();
        }

        return DB::table(config('ai.conversations.tables.messages', 'agent_conversation_messages'))
            ->where('conversation_id', $conversationId)
            ->when($holder->summarized_until, fn ($query, $id) => $query->where('id', '>', $id))
            ->orderByDesc('id')
            ->get(['id', 'role', 'content', 'steps']);
    }

    /**
     * What a row sends again: its text once, then what its steps add to it (tool calls with their results,
     * replay blocks), not their copy of the text nor their reasoning.
     */
    private static function size(object $row): int
    {
        $steps = collect(json_decode((string) $row->steps, true) ?: [])
            ->map(fn (mixed $step): mixed => is_array($step) ? array_diff_key($step, ['content' => true, 'reasoning' => true]) : $step)
            ->filter(fn (mixed $step): bool => $step !== [] && array_filter((array) $step) !== []);

        return strlen((string) $row->content) + ($steps->isEmpty() ? 0 : strlen((string) json_encode($steps->values()->all())));
    }
}
