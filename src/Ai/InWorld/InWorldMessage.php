<?php

namespace Magicoli\AssistantMcpEngine\Ai\InWorld;

use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;

/**
 * A message an avatar received in-world, as its connector forwards it.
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
    ) {}

    /** The user message stored in the conversation: who said it, then what. */
    public function prompt(): string
    {
        $sender = $this->senderId ? "{$this->senderName} ({$this->senderId})" : $this->senderName;

        return "[{$this->channel}] {$sender}:\n{$this->text}";
    }
}
