<?php

namespace Magicoli\AssistantMcpEngine\Support\Ai;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\Data\ToolResult;
use Laravel\Ai\Responses\StreamedAgentResponse;
use Laravel\Ai\Storage\DatabaseConversationStore;
use Magicoli\AssistantMcpEngine\Ai\Tools\McpServerTool;

/**
 * laravel/ai's store, whose history keeps the text of a past turn but not the tools it used: here a
 * completed turn's reply ends with a short record of its tool calls and of the pages its provider read,
 * so the model knows what it really did and read. A turn that was not streamed keeps the reply it gave,
 * without the text of its earlier steps, and a record the model wrote itself is never kept. A stored
 * tool result too large for the model is replayed as a short note, so an old conversation heals.
 */
class RecordingConversationStore extends DatabaseConversationStore
{
    /** Arguments shown per call, and characters per argument. */
    private const ARGUMENTS = 3;

    private const ARGUMENT_LENGTH = 100;

    protected function contentFor(AgentResponse $response, Collection $steps): string
    {
        $content = $response instanceof StreamedAgentResponse ? parent::contentFor($response, $steps) : $response->text;

        // A record the model wrote itself, imitating its history: the real one is added when replayed.
        return trim((string) preg_replace('/^\s*⟦tools used[^⟧]*⟧\s*$/mu', '', $content));
    }

    protected function assistantTurnFrom(object $record): array
    {
        $messages = array_map($this->withoutOversizedResults(...), parent::assistantTurnFrom($record));
        $line = $record->status === 'completed' ? $this->toolRecord($this->decodedSteps($record)->all()) : '';

        if ($line === '') {
            return $messages;
        }

        foreach (array_reverse(array_keys($messages)) as $index) {
            $message = $messages[$index];

            if ($message instanceof AssistantMessage && $message->replayBlocks === []) {
                $messages[$index] = new AssistantMessage(trim($message->content."\n\n".$line), $message->toolCalls, [], $message->replayBlocksProvider);

                return $messages;
            }
        }

        return [...$messages, new AssistantMessage($line)];
    }

    /** A stored tool result too large for the model (see McpServerTool) is replayed as the note it gets now. */
    private function withoutOversizedResults(Message $message): Message
    {
        if ($message instanceof ToolResultMessage) {
            $message->toolResults->each(function (ToolResult $result): void {
                $characters = mb_strlen($result->text());

                if ($characters > McpServerTool::MAX_RESULT_CHARACTERS) {
                    $result->result = McpServerTool::tooLarge($characters);
                }
            });
        }

        return $message;
    }

    /**
     * "⟦tools used: name(key: value, …); …⟧", or '' for a turn that used none.
     *
     * @param  list<array<string, mixed>>  $steps
     */
    private function toolRecord(array $steps): string
    {
        $calls = collect($steps)->flatMap(fn (array $step): array => [
            ...collect($step['tool_calls'] ?? [])->map(fn (array $call): string => $this->call((string) ($call['name'] ?? '?'), (array) ($call['arguments'] ?? [])))->all(),
            ...collect($step['provider_tool_calls'] ?? [])
                ->filter(fn (array $call): bool => ($call['type'] ?? '') === 'server_tool_use')
                ->map(fn (array $call): string => $this->call((string) ($call['data']['name'] ?? '?'), (array) ($call['data']['input'] ?? [])))
                ->all(),
        ])->unique()->values();

        return $calls->isEmpty() ? '' : '⟦tools used: '.$calls->implode('; ').'⟧';
    }

    /** @param  array<string, mixed>  $arguments */
    private function call(string $name, array $arguments): string
    {
        $shown = collect($arguments)
            ->filter(fn (mixed $value): bool => is_scalar($value) && $value !== '')
            ->take(self::ARGUMENTS)
            ->map(fn (mixed $value, string $key): string => "{$key}: ".Str::limit(preg_replace('/\s+/u', ' ', (string) $value), self::ARGUMENT_LENGTH))
            ->implode(', ');

        return "{$name}({$shown})";
    }
}
