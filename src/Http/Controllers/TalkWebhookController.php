<?php

namespace Magicoli\AssistantMcpEngine\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Magicoli\AssistantMcpEngine\Jobs\TalkTurn;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Support\Talk\TalkBot;

/**
 * Receives what Nextcloud Talk posts to an assistant's webhook bot. Only a message signed with the
 * bot's secret and written by the one allowed Nextcloud user starts a turn; everything else is
 * acknowledged and dropped, unanswered.
 */
class TalkWebhookController
{
    public function __invoke(Request $request, string $assistant): Response
    {
        $assistant = Assistant::where('slug', $assistant)->first();
        $bot = $assistant ? TalkBot::for($assistant) : null;

        abort_unless($bot, 404);
        abort_unless($bot->verifies($request), 401);

        $payload = $request->json()->all();
        // A chat message is a Create. A shared file (photo, voice message...) is a system message, an
        // Activity: Talk 23 names it "message" (its raw name is empty), older versions file_shared.
        $isMessage = ($payload['type'] ?? null) === 'Create'
            || (($payload['type'] ?? null) === 'Activity' && in_array($payload['object']['name'] ?? null, ['message', 'file_shared'], true));
        $actor = (string) ($payload['actor']['id'] ?? '');
        $token = (string) ($payload['target']['id'] ?? '');

        if ($isMessage && $token !== '' && isset($payload['object']['id'])) {
            $bot->noteMessage($token, (int) $payload['object']['id']);
        }

        if (! $isMessage || $token === '' || blank($bot->allowedActor()) || ! hash_equals($bot->allowedActor(), $actor)) {
            return response()->noContent(200);
        }

        $content = json_decode((string) ($payload['object']['content'] ?? ''), true);
        $parameters = (array) ($content['parameters'] ?? []);
        $message = trim($this->withParameters((string) ($content['message'] ?? ''), $parameters));
        $files = collect($parameters)
            ->filter(fn (mixed $parameter): bool => is_array($parameter) && ($parameter['type'] ?? null) === 'file' && filled($parameter['id'] ?? null))
            ->map(fn (array $file): array => [
                'id' => (string) $file['id'],
                'name' => (string) ($file['name'] ?? $file['id']),
                'mimetype' => (string) ($file['mimetype'] ?? ''),
                'preview' => ($file['preview-available'] ?? 'no') === 'yes',
            ])
            ->values()
            ->all();

        // Even with nothing readable, the turn runs: it tells the person so rather than staying silent.
        TalkTurn::dispatch($assistant->id, $token, $message, isset($payload['object']['id']) ? (int) $payload['object']['id'] : null, $files);

        return response()->noContent(200);
    }

    /**
     * The message as the person sees it: Talk writes mentions and files as {placeholders}. Files
     * travel apart, so their placeholders leave the text: what remains is the caption.
     *
     * @param  array<string, mixed>  $parameters
     */
    private function withParameters(string $message, array $parameters): string
    {
        return preg_replace_callback('/\{([a-z0-9_-]+)\}/i', fn (array $match): string => ($parameters[$match[1]]['type'] ?? null) === 'file'
            ? ''
            : (string) ($parameters[$match[1]]['name'] ?? $match[0]), $message);
    }
}
