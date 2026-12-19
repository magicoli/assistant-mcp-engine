<?php

namespace Magicoli\AssistantMcpEngine\Support\Talk;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Magicoli\AssistantMcpEngine\Models\Assistant;

/**
 * An assistant's Nextcloud Talk webhook bot: verifies what Talk posts to it, and posts messages
 * back through the bot API. Both sides sign with HMAC-SHA256 over a random value and the
 * content, using the secret the bot was installed with.
 */
final readonly class TalkBot
{
    /** Talk's limit for one message. */
    private const MAX_LENGTH = 32000;

    public function __construct(private Assistant $assistant, private string $secret) {}

    /** The assistant's bot, or null when it has none. */
    public static function for(Assistant $assistant): ?self
    {
        return filled($assistant->talk_secret) ? new self($assistant, $assistant->talk_secret) : null;
    }

    /** Whether $request was signed by Talk with this bot's secret. */
    public function verifies(Request $request): bool
    {
        $random = (string) $request->header('X-Nextcloud-Talk-Random');
        $signature = strtolower((string) $request->header('X-Nextcloud-Talk-Signature'));

        return $random !== '' && $signature !== ''
            && hash_equals(hash_hmac('sha256', $random.$request->getContent(), $this->secret), $signature);
    }

    /** The Nextcloud actor allowed to talk to the assistant, e.g. "users/<user id>". */
    public function allowedActor(): ?string
    {
        return $this->assistant->options['talk']['actor'] ?? null;
    }

    /** Keeps the id of the latest message received in the conversation $token. */
    public function noteMessage(string $token, int $id): void
    {
        if ($id > (int) $this->latestMessage($token)) {
            Cache::put($this->latestMessageKey($token), $id, now()->addWeek());
        }
    }

    /** The id of the latest message received in the conversation $token, if any. */
    public function latestMessage(string $token): ?int
    {
        return Cache::get($this->latestMessageKey($token));
    }

    private function latestMessageKey(string $token): string
    {
        return "talk:{$this->assistant->id}:{$token}:latest-message";
    }

    /** Posts $message in the conversation $token, in pieces when it is longer than Talk takes. */
    public function send(string $token, string $message, ?int $replyTo = null): void
    {
        foreach (mb_str_split($message, self::MAX_LENGTH) ?: [''] as $index => $part) {
            $random = bin2hex(random_bytes(32));

            Http::withHeaders([
                'OCS-APIRequest' => 'true',
                'X-Nextcloud-Talk-Bot-Random' => $random,
                'X-Nextcloud-Talk-Bot-Signature' => hash_hmac('sha256', $random.$part, $this->secret),
            ])->acceptJson()->asJson()
                ->post(rtrim((string) config('assistant-mcp-engine.files.url'), '/')."/ocs/v2.php/apps/spreed/api/v1/bot/{$token}/message", array_filter([
                    'message' => $part,
                    'replyTo' => $index === 0 ? $replyTo : null,
                ], fn (mixed $value): bool => $value !== null))
                ->throw();
        }
    }
}
