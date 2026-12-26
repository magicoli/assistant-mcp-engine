<?php

namespace Magicoli\AssistantMcpEngine\Support\Ai;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Laravel\Ai\Exceptions\NoSuchToolException;
use Magicoli\AssistantMcpEngine\Ai\InWorld\InWorldMessage;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;
use Magicoli\AssistantMcpEngine\Models\AssistantTalkConversation;
use Magicoli\AssistantMcpEngine\Support\Talk\TalkBot;
use Throwable;

/**
 * An outage of an assistant's AI provider (credit, access, model, quota): the person gets a plain, true line,
 * the handler hears of it once per outage (in-world IM, and Talk when the assistant has it), and once more
 * when the provider answers again. Same words as the OpenSim connector says for its own harness.
 */
class ProviderOutage
{
    private const CREDIT = '/credit balance|billing|purchase credits|payment required|\b402\b|insufficient.?(funds|balance|credits?)|insufficient_quota|out of credits/i';

    private const ACCESS = '/\b401\b|\b403\b|authentication|invalid.?(api.?)?key|invalid x-api-key|unauthori[sz]ed|permission.?denied|forbidden|api key/i';

    private const MODEL = '/model.{0,60}(not found|not available|does not exist|unavailable|not supported|deprecated)|no such model|unknown model|model_not_found/i';

    private const QUOTA = '/quota|rate.?limit|too many requests|\b429\b/i';

    /** What kind of outage a failure is (credit first: an "insufficient quota" is a bill to pay), or null. */
    public static function kind(Throwable $exception): ?string
    {
        // The model's own mistake (a tool it does not have), not the provider refusing: no outage.
        if ($exception instanceof NoSuchToolException) {
            return null;
        }

        $reason = ClassifyAiException::reason($exception);
        $words = ProviderFailures::answer($exception);

        return match (true) {
            $reason === 'insufficient_credits' || preg_match(self::CREDIT, $words) === 1 => 'credit',
            $reason === 'auth_failed' || preg_match(self::ACCESS, $words) === 1 => 'access',
            preg_match(self::MODEL, $words) === 1 => 'model',
            $reason === 'rate_limited' || preg_match(self::QUOTA, $words) === 1 => 'quota',
            default => null,
        };
    }

    /** Keeps who the avatar's handler is (id, name), from the handler's own messages. */
    public static function noteHandler(InWorldMessage $message): void
    {
        if ($message->fromHandler && $message->senderId) {
            Cache::forever(self::handlerKey($message->avatar), ['id' => $message->senderId, 'name' => $message->senderName]);
        }
    }

    /**
     * The line the person gets. The handler: what is wrong, and that they will hear when it works again.
     * Anyone else: a small technical hitch, the team knows; never why (no « out of credit » to visitors), in
     * the assistant's own gender.
     */
    public static function reply(InWorldMessage $message, string $kind, ?string $locale): string
    {
        if ($message->fromHandler) {
            return __('avatars.outage.to_handler', ['reason' => __("avatars.outage.reasons.{$kind}", locale: $locale)], $locale);
        }

        $gender = in_array($message->avatar->assistant->option('gender'), ['female', 'male'], true) ? $message->avatar->assistant->option('gender') : 'other';

        return __("avatars.outage.to_visitors.{$gender}", locale: $locale);
    }

    /** The start of an outage alerts the handler once, unless the handler is the one who just heard it. */
    public static function started(InWorldMessage $message, string $kind, Throwable $exception, ?string $locale): void
    {
        $assistant = $message->avatar->assistant;

        if (! Cache::add(self::outageKey($assistant), now()->toIso8601String())) {
            return;
        }

        if ($message->fromHandler) {
            return;
        }

        $words = str(ProviderFailures::answer($exception))->squish()->limit(200, '…');
        self::tellHandler($message->avatar, __('avatars.outage.alert', [
            'since' => now()->utc()->format('H:i'),
            'reason' => __("avatars.outage.reasons.{$kind}", locale: $locale),
            'words' => $words,
        ], $locale));
    }

    /** The first answer after an outage tells the handler it works again. */
    public static function ended(AssistantAvatar $avatar, ?string $locale): void
    {
        if (Cache::pull(self::outageKey($avatar->assistant)) !== null) {
            self::tellHandler($avatar, __('avatars.outage.back', locale: $locale));
        }
    }

    private static function tellHandler(AssistantAvatar $avatar, string $text): void
    {
        $handler = Cache::get(self::handlerKey($avatar));

        try {
            if ($handler['id'] ?? null) {
                $avatar->mcpClient()->callTool('send_instant_message', ['agentId' => $handler['id'], 'message' => $text]);
            }
        } catch (Throwable $exception) {
            Log::warning("Avatar {$avatar->getKey()}: the handler was not told of the provider outage in-world.", ['message' => $exception->getMessage()]);
        }

        try {
            $talk = TalkBot::for($avatar->assistant);
            $token = AssistantTalkConversation::where('assistant_id', $avatar->assistant_id)->latest('updated_at')->value('token');

            if ($talk && $token) {
                $talk->send($token, $text);
            }
        } catch (Throwable $exception) {
            Log::warning("Avatar {$avatar->getKey()}: the handler was not told of the provider outage on Talk.", ['message' => $exception->getMessage()]);
        }
    }

    private static function handlerKey(AssistantAvatar $avatar): string
    {
        return "assistant-avatar-handler:{$avatar->getKey()}";
    }

    private static function outageKey(Assistant $assistant): string
    {
        return "assistant-provider-outage:{$assistant->getKey()}";
    }
}
