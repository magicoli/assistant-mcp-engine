<?php

namespace Magicoli\AssistantMcpEngine\Ai\InWorld;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Magicoli\AssistantMcpEngine\Jobs\DeliverInWorldOutput;
use Magicoli\AssistantMcpEngine\Models\AssistantInWorldTurn;
use Throwable;

/**
 * The lines a queued in-world turn sends back to its connector, through the connector's own tool
 * TOOL: "text" (kept in the contract, not sent today) and "reply" (the end of the turn; a failed one also
 * carries "error", the provider's own words for the connector's logs, never shown), numbered
 * from 1 per turn and kept on the turn. They go in order; one the connector did not take is tried again,
 * with the ones after it, for 'in_world.queued.delivery_minutes' (see DeliverInWorldOutput). The
 * connector takes a (turn, seq) it already has without saying it again.
 */
final class TurnOutput
{
    /** The connector tool that takes the lines; never shown to the model (see AvatarTools). */
    public const TOOL = 'pamcp_turn_output';

    /**
     * Adds a line to the turn and sends what is not sent yet.
     *
     * @param  array<string, mixed>  $line  type, then text, or reply and status
     */
    public static function add(AssistantInWorldTurn $turn, array $line, array $messages = []): void
    {
        DB::transaction(function () use ($turn, $line, $messages): void {
            $row = AssistantInWorldTurn::query()->lockForUpdate()->findOrFail($turn->getKey());
            $outputs = $row->outputs ?? [];
            $outputs[] = [...$line, 'seq' => count($outputs) + 1, 'messages' => $messages, 'delivered' => false];
            $row->update(['outputs' => $outputs]);
        });

        self::deliver($turn);
    }

    /** Sends the turn's lines not sent yet, in order; false when one did not go (it is tried again later). */
    public static function deliver(AssistantInWorldTurn $turn): bool
    {
        $turn = $turn->fresh(['conversation.avatar']);

        foreach ($turn->outputs ?? [] as $index => $line) {
            if ($line['delivered']) {
                continue;
            }

            if (! self::send($turn, $line)) {
                self::later($turn);

                return false;
            }

            DB::transaction(function () use ($turn, $index): void {
                $row = AssistantInWorldTurn::query()->lockForUpdate()->findOrFail($turn->getKey());
                $outputs = $row->outputs;
                $outputs[$index]['delivered'] = true;
                $row->update(['outputs' => $outputs]);
            });
        }

        return true;
    }

    /** @param  array<string, mixed>  $line */
    private static function send(AssistantInWorldTurn $turn, array $line): bool
    {
        $conversation = $turn->conversation;
        $arguments = array_filter([
            'turn' => $turn->getKey(),
            'seq' => $line['seq'],
            'conversation' => $conversation->key,
            'channel' => $turn->message['channel'] ?? null,
            'type' => $line['type'],
            'text' => $line['text'] ?? null,
            'reply' => $line['reply'] ?? null,
            'status' => $line['status'] ?? null,
            'error' => $line['error'] ?? null,
            'system' => ($line['system'] ?? false) ?: null,
            'subtask' => ($line['subtask'] ?? false) ?: null,
            'messages' => $line['messages'] ?? [],
        ], fn (mixed $value): bool => $value !== null && $value !== []);

        try {
            $result = $conversation->avatar->mcpClient()->callTool(self::TOOL, $arguments);

            if ($result->isError) {
                Log::warning('The connector refused a line of an in-world turn.', ['turn' => $turn->getKey(), 'seq' => $line['seq'], 'answer' => mb_substr($result->text(), 0, 300)]);
            }

            return ! $result->isError;
        } catch (Throwable $exception) {
            Log::warning('A line of an in-world turn did not reach the connector; it is tried again.', ['turn' => $turn->getKey(), 'seq' => $line['seq'], 'message' => $exception->getMessage()]);

            return false;
        }
    }

    /** One retry job at a time per turn, until 'delivery_minutes' after the first line that did not go. */
    private static function later(AssistantInWorldTurn $turn): void
    {
        $until = Cache::remember("assistant-in-world-delivery-until:{$turn->getKey()}", now()->addDay(),
            fn (): int => now()->addMinutes((int) config('assistant-mcp-engine.in_world.queued.delivery_minutes', 10))->getTimestamp());

        if (now()->getTimestamp() > $until) {
            Log::error('The lines of an in-world turn never reached the connector; they are given up.', ['turn' => $turn->getKey()]);

            return;
        }

        if (Cache::add("assistant-in-world-delivery:{$turn->getKey()}", true, 30)) {
            DeliverInWorldOutput::dispatch($turn->getKey())->delay(now()->addSeconds(10));
        }
    }
}
