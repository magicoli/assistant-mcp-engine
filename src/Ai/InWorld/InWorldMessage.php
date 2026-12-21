<?php

namespace Magicoli\AssistantMcpEngine\Ai\InWorld;

use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;

/**
 * A message an avatar received in-world, as its connector forwards it. $fromHandler is the
 * connector's word that the sender is the avatar's handler.
 */
final class InWorldMessage
{
    public function __construct(
        public readonly AssistantAvatar $avatar,
        public readonly string $key,
        public readonly string $channel,
        public readonly string $senderName,
        public readonly ?string $senderId,
        public readonly string $text,
        public readonly bool $fromHandler = false,
    ) {}

    /** The user message stored in the conversation: who said it (the handler marked as the owner), then what. */
    public function prompt(): string
    {
        $marks = implode(', ', array_filter([$this->senderId, $this->fromHandler ? 'owner' : null]));
        $sender = $marks !== '' ? "{$this->senderName} ({$marks})" : $this->senderName;

        return "[{$this->channel}] {$sender}:\n{$this->text}";
    }

    /** A reply without the header of prompt() that a model may copy at its start ("[im] Name :"). */
    public static function withoutHeader(string $reply): string
    {
        $reply = preg_replace('/^\s*\[(?:local|im|group)\][^\n:]{0,200}:[ \t]*\n?/u', '', $reply, 1) ?? $reply;

        return trim(preg_replace('/\s*⟦tools used[^⟧]*⟧\s*/u', ' ', $reply) ?? $reply);
    }
}
