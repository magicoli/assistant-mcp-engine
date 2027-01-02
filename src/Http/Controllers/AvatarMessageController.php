<?php

namespace Magicoli\AssistantMcpEngine\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Magicoli\AssistantMcpEngine\Ai\InWorld\InWorldMessage;
use Magicoli\AssistantMcpEngine\Ai\InWorld\InWorldTurn;
use Magicoli\AssistantMcpEngine\Jobs\RunInWorldTurn;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;
use Magicoli\AssistantMcpEngine\Models\AssistantIgnoredPerson;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * POST /api/assistants/{assistant}/avatars/{avatar}/messages: a message the avatar received in-world.
 * Answers with the reply to send back to the same place (markers %not_for_me% and %quit% included)
 * and a status: ok, late (answered after the time for tools), busy (held for the conversation's next
 * turn), timeout or failed (reply is a short excuse). kind "note" marks the connector's own note,
 * context its part around a message.
 *
 * A connector that accepts application/x-ndjson reads the answer as one {"type":"reply",...} line with the
 * fields above (text lines are no longer sent: the reply carries everything).
 *
 * With "delivery": "push" (and the connector's own message "id"), the message is answered on the queue, with
 * no limit on the turn: 202 {"status":"queued","turn":...} at once, and the turn's lines go back to the
 * connector's tool pamcp_turn_output (see RunInWorldTurn and TurnOutput). A [route] progress note is still
 * answered in the request.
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
            'route' => ['sometimes', 'array'],
            'route.walk' => ['required_with:route', 'string', 'max:100'],
            'route.event' => ['required_with:route', 'in:progress,arrived,blocked'],
            'route.seq' => ['sometimes', 'integer', 'min:0'],
            'route.occasion' => ['sometimes', 'nullable', 'string', 'max:30'],
            'route.name' => ['sometimes', 'nullable', 'string', 'max:200'],
            'route.region' => ['sometimes', 'nullable', 'string', 'max:100'],
            'route.done_m' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'route.left_m' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'route.from' => ['sometimes', 'nullable', 'string', 'max:200'],
            'route.to' => ['sometimes', 'nullable', 'string', 'max:200'],
            'context' => ['nullable', 'string', 'max:20000'],
            'delivery' => ['sometimes', 'in:push'],
            'id' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);

        $lines = in_array(self::LINES, $request->getAcceptableContentTypes(), true);

        // Someone who asked not to be listened to, on a connector that does not know it yet: their words go no further.
        $unheard = $data['channel'] !== 'im' && ! ($data['sender']['handler'] ?? false) && ($data['kind'] ?? 'message') !== 'note'
            && AssistantIgnoredPerson::ignores($data['sender']['id'] ?? null, $assistant->owner_id);

        $message = new InWorldMessage(
            avatar: $avatar,
            key: $data['conversation'],
            channel: $data['channel'],
            senderName: $data['sender']['name'],
            senderId: $data['sender']['id'] ?? null,
            text: $unheard ? '' : $data['text'],
            fromHandler: (bool) ($data['sender']['handler'] ?? false),
            fromMember: (bool) ($data['sender']['member'] ?? false),
            note: ($data['kind'] ?? 'message') === 'note',
            context: $unheard ? null : $data['context'] ?? null,
            announces: $lines,
            retry: (bool) ($data['retry'] ?? false),
            route: $data['route'] ?? null,
        );

        if (($data['delivery'] ?? null) === 'push' && ! $message->routeProgress()) {
            return response()->json(RunInWorldTurn::accept($message, $data['id'] ?? null), 202);
        }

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

            $result = $turn->handle($message);

            $write(['type' => 'reply', ...$result]);
        }, 200, ['Content-Type' => self::LINES, 'Cache-Control' => 'no-cache', 'X-Accel-Buffering' => 'no']);
    }
}
