<?php

namespace Magicoli\AssistantMcpEngine\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Laravel\Ai\Streaming\Events\StreamEvent;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\ToolCall;
use Laravel\Ai\Streaming\Events\ToolResult;
use Magicoli\AssistantMcpEngine\Models\AssistantChatRun;
use Magicoli\AssistantMcpEngine\Support\Ai\ChatTurn;
use Magicoli\AssistantMcpEngine\Support\Ai\ClassifyAiException;
use Magicoli\AssistantMcpEngine\Support\Ai\ToolRecord;
use RuntimeException;
use Throwable;

/**
 * Runs a chat turn a chat app asked for (see HermesController), the web chat's turn (see ChatTurn), and writes
 * what it streams into its run as numbered events: text, tools, then completed, failed or cancelled. A stop
 * asked meanwhile ends it at its next event; a message not answered stays in the conversation.
 */
class RunChatTurn implements ShouldQueue
{
    use Queueable;

    /** Seconds between two text events: the deltas in between are sent together. */
    private const TEXT_EVERY = 0.25;

    public int $tries = 1;

    public function __construct(public string $runId, public string $prompt) {}

    public function handle(): void
    {
        $run = AssistantChatRun::find($this->runId);

        if (! $run || ! $run->active()) {
            return;
        }

        $chat = $run->chat;

        // A stop asked before it started stays asked: the turn ends at its first event.
        if ($run->status === 'queued') {
            $run->update(['status' => 'running']);
        }

        $run->record('run.started');

        $turn = ChatTurn::prepare($chat->user, $chat->assistant, $run->conversation_id, $this->prompt);
        $since = $turn->agent->lastMessageId();
        $text = '';
        $lastText = microtime(true);
        $flush = function () use ($run, &$text, &$lastText): void {
            if ($text !== '') {
                $run->record('message.delta', ['delta' => $text]);
                $text = '';
            }
            $lastText = microtime(true);
        };
        $response = null;

        try {
            $turn->agent->stream($this->prompt, [], $turn->providers)
                ->each(function (StreamEvent $event) use ($run, &$text, &$lastText, $flush): void {
                    if ($run->fresh()?->status === 'stopping') {
                        throw new RuntimeException('stopped');
                    }

                    if ($event instanceof TextDelta) {
                        $text .= $event->delta;

                        if (microtime(true) - $lastText >= self::TEXT_EVERY) {
                            $flush();
                        }

                        return;
                    }

                    if ($event instanceof ToolCall) {
                        $flush();
                        $run->record('tool.started', ['tool' => $event->toolCall->name, 'preview' => Str::limit(json_encode($event->toolCall->arguments, JSON_UNESCAPED_UNICODE) ?: '', 120)]);
                    } elseif ($event instanceof ToolResult) {
                        $flush();
                        $run->record('tool.completed', ['tool' => $event->toolResult->name, 'error' => $event->successful ? null : Str::limit((string) $event->error, 200)]);
                    }
                })
                ->then(function ($streamed) use (&$response): void {
                    $response = $streamed;
                });
        } catch (Throwable $exception) {
            $flush();
            $turn->agent->keepUnanswered($this->prompt, [], $since);
            $stopped = $exception->getMessage() === 'stopped' && $run->fresh()?->status === 'stopping';

            if (! $stopped) {
                report($exception);
            }

            $reason = $stopped ? null : (string) (ClassifyAiException::reason($exception) ?? 'failed');
            $run->update(['status' => $stopped ? 'cancelled' : 'failed', 'error' => $reason, 'conversation_id' => $run->conversation_id ?? $turn->agent->currentConversation()]);
            $locale = $chat->user?->locale;
            $message = trans()->has("chat.stream_failed_{$reason}") ? __("chat.stream_failed_{$reason}", locale: $locale) : __('chat.stream_failed', locale: $locale);
            $run->record($stopped ? 'run.cancelled' : 'run.failed', $stopped ? [] : ['error' => $message]);

            return;
        }

        $flush();
        $conversationId = $response?->conversationId ?? $turn->agent->currentConversation();
        $turn->chat->adopt($conversationId);
        $output = $response ? ToolRecord::answer($response) : '';
        $run->update(['status' => 'completed', 'output' => $output, 'conversation_id' => $conversationId]);
        $run->record('run.completed', ['output' => $output]);
    }
}
