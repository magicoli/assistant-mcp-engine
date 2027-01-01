<?php

namespace Magicoli\AssistantMcpEngine\Ai\InWorld;

use Illuminate\Support\Str;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;
use Magicoli\AssistantMcpEngine\Support\Ai\ToolRecord;

/**
 * A message an avatar received in-world, as its connector forwards it. $fromHandler is the
 * connector's word that the sender is the avatar's handler, $fromMember that they are a member of its group. A $note is the connector's own word
 * (presence, resume), which no one in-world said; $context is the connector's part around a message.
 * $announces: the connector sends at once what the model writes before its tools. $queued: the turn runs on the
 * queue, with no limit on its length, and its lines are pushed back to the connector (see RunInWorldTurn).
 */
final class InWorldMessage
{
    /** The header of a stored connector note, which the web chat shows apart from the handler's words. */
    public const NOTE_HEADER = '[note] connector:';

    private const NOBODY = '00000000-0000-0000-0000-000000000000';

    public function __construct(
        public readonly AssistantAvatar $avatar,
        public readonly string $key,
        public readonly string $channel,
        public readonly string $senderName,
        public readonly ?string $senderId,
        public readonly string $text,
        public readonly bool $fromHandler = false,
        public readonly bool $fromMember = false,
        public readonly bool $note = false,
        public readonly ?string $context = null,
        public readonly bool $announces = false,
        public readonly bool $retry = false,
        public readonly ?array $route = null,
        public readonly bool $queued = false,
    ) {}

    /** What a queued turn keeps of the message, to read it back on the queue (see fromPayload()). */
    public function toPayload(): array
    {
        return [
            'key' => $this->key, 'channel' => $this->channel, 'sender_name' => $this->senderName, 'sender_id' => $this->senderId,
            'text' => $this->text, 'handler' => $this->fromHandler, 'member' => $this->fromMember, 'note' => $this->note,
            'context' => $this->context, 'route' => $this->route,
        ];
    }

    public static function fromPayload(AssistantAvatar $avatar, array $payload): self
    {
        return new self(
            avatar: $avatar,
            key: $payload['key'],
            channel: $payload['channel'],
            senderName: $payload['sender_name'],
            senderId: $payload['sender_id'] ?? null,
            text: $payload['text'],
            fromHandler: (bool) ($payload['handler'] ?? false),
            fromMember: (bool) ($payload['member'] ?? false),
            note: (bool) ($payload['note'] ?? false),
            context: $payload['context'] ?? null,
            announces: true,
            route: $payload['route'] ?? null,
            queued: true,
        );
    }

    /** A note from the connector along a route_walk: a chance for a remark, not a request (see RouteRemark). */
    public function routeProgress(): bool
    {
        return $this->note && ($this->route['event'] ?? null) === 'progress' && filled($this->route['walk'] ?? null);
    }

    /** The connector's note that a route_walk arrived or was blocked. */
    public function routeEnd(): bool
    {
        return $this->note && in_array($this->route['event'] ?? null, ['arrived', 'blocked'], true) && filled($this->route['walk'] ?? null);
    }

    /**
     * Neither the handler nor a member of the avatar's group: a stranger, who gets the visitor turn (see
     * InstructionsBuilder::visitor() and PersonalAssistant::visitorTools()).
     */
    public function fromVisitor(): bool
    {
        return ! $this->fromHandler && ! $this->fromMember;
    }

    /** Someone else than the handler, known by their avatar id: what they said before is theirs to find again. */
    public function aboutPerson(): bool
    {
        return ! $this->note && ! $this->fromHandler && $this->senderId !== self::NOBODY && Str::isUuid($this->senderId);
    }

    /** The user message stored in the conversation: who said it (the handler marked as the owner), then what. */
    public function prompt(): string
    {
        if ($this->note) {
            return self::NOTE_HEADER."\n{$this->text}";
        }

        $marks = implode(', ', array_filter([$this->senderId, $this->fromHandler ? 'owner' : ($this->fromMember ? 'group member' : null)]));
        $sender = $marks !== '' ? "{$this->senderName} ({$marks})" : $this->senderName;

        $words = "[{$this->channel}] {$sender}:\n{$this->text}";

        return filled($this->context) ? $words."\n\n".self::NOTE_HEADER."\n{$this->context}" : $words;
    }

    /** A reply without the header of prompt() that a model may copy at its start ("[im] Name :"). */
    public static function withoutHeader(string $reply): string
    {
        $reply = preg_replace('/^\s*\[(?:local|im|group)\][^\n:]{0,200}:[ \t]*\n?/u', '', $reply, 1) ?? $reply;

        return ToolRecord::strip($reply);
    }
}
