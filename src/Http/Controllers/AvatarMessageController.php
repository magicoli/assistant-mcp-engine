<?php

namespace Magicoli\AssistantMcpEngine\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Magicoli\AssistantMcpEngine\Ai\InWorld\InWorldMessage;
use Magicoli\AssistantMcpEngine\Ai\InWorld\InWorldTurn;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * POST /api/assistants/{assistant}/avatars/{avatar}/messages: a message the avatar received in-world.
 * Answers with the reply to send back to the same place (markers %not_for_me% and %quit% included)
 * and a status: ok, late (answered after the time for tools), busy (held for the conversation's next
 * turn), timeout or failed (reply is a short excuse). kind "note" marks the connector's own note,
 * context its part around a message.
 *
 * A connector that accepts application/x-ndjson reads the answer line by line: at most one
 * {"type":"text","text":...}, the text the model wrote before its tools, as soon as it is written,
 * then {"type":"reply",...} with the fields above.
 */
class AvatarMessageController
{
    public const LINES = 'application/x-ndjson';

    public function __invoke(Request $request, Assistant $assistant, AssistantAvatar $avatar, InWorldTurn $turn): JsonResponse|StreamedResponse
    {
        abort_unless($avatar->acceptsConnector($request->user(), $assistant), 403);

        $data = $request->validate([
            'conversation' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_.:-]+$/'],
            'channel' => ['required', 'in:local,im,group'],
            'sender.name' => ['required', 'string', 'max:100'],
            'sender.id' => ['nullable', 'string', 'max:64'],
            'sender.handler' => ['sometimes', 'boolean'],
            'sender.member' => ['sometimes', 'boolean'],
            'text' => ['required', 'string', 'max:20000'],
            'kind' => ['sometimes', 'in:message,note'],
            'retry' => ['sometimes', 'boolean'],
            'context' => ['nullable', 'string', 'max:20000'],
        ]);

        $lines = in_array(self::LINES, $request->getAcceptableContentTypes(), true);

        $message = new InWorldMessage(
            avatar: $avatar,
            key: $data['conversation'],
            channel: $data['channel'],
            senderName: $data['sender']['name'],
            senderId: $data['sender']['id'] ?? null,
            text: $data['text'],
            fromHandler: (bool) ($data['sender']['handler'] ?? false),
            fromMember: (bool) ($data['sender']['member'] ?? false),
            note: ($data['kind'] ?? 'message') === 'note',
            context: $data['context'] ?? null,
            announces: $lines,
            retry: (bool) ($data['retry'] ?? false),
        );

        if (! $lines) {
            return response()->json($turn->handle($message));
        }

        return response()->stream(function () use ($turn, $message): void {
            $write = function (array $line): void {
                echo json_encode($line, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";

                if (ob_get_level() > 0) {
                    ob_flush();
                }

                flush();
            };

            $result = $turn->handle($message, fn (string $text) => $write(['type' => 'text', 'text' => $text]));

            $write(['type' => 'reply', ...$result]);
        }, 200, ['Content-Type' => self::LINES, 'Cache-Control' => 'no-cache', 'X-Accel-Buffering' => 'no']);
    }
}
