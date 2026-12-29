<?php

namespace Magicoli\AssistantMcpEngine\Ai\InWorld;

use Illuminate\Support\Facades\Log;
use Laravel\Ai\Contracts\ConversationStore;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Models\Conversation;
use Magicoli\AssistantMcpEngine\Ai\Agents\PersonalAssistant;
use Magicoli\AssistantMcpEngine\Models\AssistantChat;
use Magicoli\AssistantMcpEngine\Models\AssistantInWorldTurn;
use Throwable;

/**
 * A text PamCP sent in the avatar's name without the model (the excuse of a failed turn), as a note in the
 * thread of the conversation it went to: the agent reads it at its next turn there, and no turn starts for
 * it. The connector marks such a text ('in_world.queued.system_mark') before it says it.
 */
final class SystemNote
{
    public static function record(AssistantInWorldTurn $turn, string $text): void
    {
        $conversation = $turn->conversation;
        $avatar = $conversation->avatar;
        $message = $turn->message;
        $holder = ($message['handler'] ?? false) && ($message['channel'] ?? null) === 'im'
            ? AssistantChat::between($avatar->assistant->owner, $avatar->assistant)
            : $conversation;
        $conversationId = $holder instanceof AssistantChat ? $holder->mainConversationId() : $conversation->conversation_id;

        if (! $conversationId || trim($text) === '') {
            return;
        }

        $mark = (string) config('assistant-mcp-engine.in_world.queued.system_mark', '[auto]');
        $said = $mark !== '' && ! str_starts_with($text, $mark) ? "{$mark} {$text}" : $text;

        try {
            resolve(ConversationStore::class)->storeUserMessage(
                $conversationId,
                Conversation::participantType($holder),
                Conversation::participantKey($holder),
                PersonalAssistant::class,
                new UserMessage(strtr((string) config('prompts.in_world_system_sent'), [
                    ':time' => now()->utc()->format('H:i'),
                    ':name' => $message['sender_name'] ?? '',
                    ':text' => $said,
                ])),
            );
        } catch (Throwable $exception) {
            Log::warning('A text sent without the model was not noted in its thread.', ['turn' => $turn->getKey(), 'message' => $exception->getMessage()]);
        }
    }
}
