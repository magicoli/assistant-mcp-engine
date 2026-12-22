<?php

namespace Magicoli\AssistantMcpEngine\Support\Ai;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Throwable;

/**
 * Keeps a long conversation within bounds: once it passes 'compact_at' characters, its older messages
 * are summarised on the holder (its summary and summarized_until), the last 'keep' characters stay
 * verbatim.
 */
class ConversationCompactor
{
    /**
     * @param  Model  $holder  carries the conversation's summary and summarized_until
     * @param  array<string, ?string>  $providers  provider => model, tried in order, with the assistant's own keys
     */
    public static function compact(Model $holder, ?string $conversationId, array $providers, ?Assistant $assistant = null): void
    {
        if (! $conversationId) {
            return;
        }

        $rows = DB::table(config('ai.conversations.tables.messages', 'agent_conversation_messages'))
            ->where('conversation_id', $conversationId)
            ->when($holder->summarized_until, fn ($query, $id) => $query->where('id', '>', $id))
            ->orderByDesc('id')
            ->get(['id', 'role', 'content', 'steps']);

        $size = fn (object $row): int => strlen((string) $row->content) + strlen((string) $row->steps);

        if ($rows->sum($size) <= config('assistant-mcp-engine.in_world.compact_at', 240000)) {
            return;
        }

        // Newest first: keep rows up to 'keep' characters, then on to the user message that starts that turn.
        $kept = 0;
        $keepCount = 0;
        foreach ($rows as $index => $row) {
            $kept += $size($row);
            $keepCount = $index + 1;

            if ($kept >= config('assistant-mcp-engine.in_world.keep', 60000) && $row->role === 'user') {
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
            $summary = Str::summarize(
                trim(($holder->summary ? "Earlier summary: {$holder->summary}\n\n" : '').$transcript),
                sentences: 15,
                provider: AssistantProviderKeys::apply($providers, $assistant),
                timeout: (int) config('assistant-mcp-engine.in_world.model_timeout', 30),
            );
        } catch (Throwable $exception) {
            Log::warning(class_basename($holder)." {$holder->getKey()}: conversation not summarised.", [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            return;
        }

        $holder->update(['summary' => $summary, 'summarized_until' => $older->last()->id]);
    }
}
