<?php

namespace Magicoli\AssistantMcpEngine\Support\Ai;

use Illuminate\Support\Str;
use Laravel\Ai\Enums\MessageStatus;
use Laravel\Ai\Models\ConversationMessage;
use Magicoli\AssistantMcpEngine\Ai\InWorld\InWorldMessage;

/**
 * A stored conversation as a person reads it, whatever app shows it: one row per turn, its content being the
 * whole reply as it was streamed (not one message per generation step), a failed turn left out, and a
 * connector note standing apart from the words it came with.
 */
final class ChatTranscript
{
    /**
     * @return list<array{id: string, role: 'user'|'assistant'|'note', content: string, created_at: mixed}>
     */
    public static function of(string $conversationId): array
    {
        return ConversationMessage::query()
            ->where('conversation_id', $conversationId)
            ->where('status', MessageStatus::Completed)
            ->orderBy('id')
            ->get(['id', 'role', 'content', 'created_at'])
            ->flatMap(fn (ConversationMessage $message): array => array_map(
                fn (array $entry): array => ['id' => (string) $message->id, ...$entry, 'created_at' => $message->created_at],
                self::entries($message->role, (string) $message->content),
            ))
            ->values()
            ->all();
    }

    /**
     * A stored message as a transcript shows it: a connector note, its own or after someone's words, stands
     * apart from them.
     *
     * @return list<array{role: string, content: string}>
     */
    public static function entries(string $role, string $content): array
    {
        $header = InWorldMessage::NOTE_HEADER."\n";

        if ($role === 'user' && str_starts_with($content, $header)) {
            return [['role' => 'note', 'content' => Str::after($content, $header)]];
        }

        if ($role !== 'user' || ! str_contains($content, "\n\n".$header)) {
            return [['role' => $role, 'content' => $content]];
        }

        return [
            ['role' => 'user', 'content' => Str::beforeLast($content, "\n\n".$header)],
            ['role' => 'note', 'content' => Str::afterLast($content, "\n\n".$header)],
        ];
    }
}
