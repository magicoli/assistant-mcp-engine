<?php

namespace Magicoli\AssistantMcpEngine\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Laravel\Ai\Files\StoredImage;
use Laravel\Ai\Responses\AgentResponse;
use Magicoli\AssistantMcpEngine\Ai\Agents\PersonalAssistant;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantChat;
use Magicoli\AssistantMcpEngine\Models\AssistantTalkConversation;
use Magicoli\AssistantMcpEngine\Support\Ai\AssistantImages;
use Magicoli\AssistantMcpEngine\Support\Ai\ConversationCompactor;
use Magicoli\AssistantMcpEngine\Support\Ai\ModelScope;
use Magicoli\AssistantMcpEngine\Support\Ai\CarryOn;
use Magicoli\AssistantMcpEngine\Support\Ai\ResolveAiModel;
use Magicoli\AssistantMcpEngine\Support\Ai\ToolRecord;
use Magicoli\AssistantMcpEngine\Support\AssistantFiles;
use Magicoli\AssistantMcpEngine\Support\Talk\TalkBot;
use Magicoli\AssistantMcpEngine\Support\Talk\TalkRoom;
use Throwable;

/**
 * One chat turn that arrived through Nextcloud Talk, run on the queue like a web chat turn, as the
 * user the assistant's Talk bot speaks for. It continues the person's main thread with the
 * assistant (see AssistantChat), tagged [talk]. The answer goes back to Talk through the bot.
 */
class TalkTurn implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 280;

    public function __construct(
        public int $assistantId,
        public string $token,
        public string $message,
        public ?int $replyTo = null,
        /** @var list<array{id: string, name: string, mimetype: string, preview: bool}> files shared with the message */
        public array $files = [],
    ) {}

    /** Photos read per message. */
    public const MAX_PHOTOS = 5;

    public function handle(): void
    {
        $assistant = Assistant::findOrFail($this->assistantId);
        $bot = TalkBot::for($assistant);
        $user = self::speaksFor($assistant);

        if (! $bot || ! $user) {
            return;
        }

        if ($this->message === '' && $this->files === []) {
            $bot->send($this->token, __('talk.unreadable', locale: $user->locale), $this->quoteIfOvertaken($bot));

            return;
        }

        $voice = collect($this->files)->filter(fn (array $file): bool => str_starts_with($file['mimetype'], 'audio/'));

        if ($voice->isNotEmpty() && $this->message === '' && $voice->count() === count($this->files)) {
            $bot->send($this->token, __('talk.voice', locale: $user->locale), $this->quoteIfOvertaken($bot));

            return;
        }

        [$images, $notRead] = $this->readPhotos($assistant);

        if ($notRead !== []) {
            $bot->send($this->token, __('talk.files_not_read', ['files' => implode(', ', $notRead)], $user->locale), $this->quoteIfOvertaken($bot));
        }

        if ($this->message === '' && $images === []) {
            return;
        }

        $chat = AssistantChat::between($user, $assistant);
        $link = AssistantTalkConversation::firstOrCreate(['assistant_id' => $assistant->id, 'token' => $this->token]);
        $providers = ResolveAiModel::chain($user, $assistant, scope: ModelScope::Talk);
        $prompt = '[talk] '.($this->message !== '' ? $this->message : __('talk.photos_only', locale: $user->locale));
        $main = $chat->mainConversationId();
        $limits = ResolveAiModel::limits($assistant, ModelScope::Talk);
        ConversationCompactor::compact($chat, $main, ResolveAiModel::summary($providers, $user, $assistant, ModelScope::Talk), $assistant, $limits['input']);

        $agent = (new PersonalAssistant($user, $assistant))->withRowLimits($limits);
        $main ? $agent->continue($main, as: $chat) : $agent->forParticipant($chat);

        $since = $agent->lastMessageId();
        app()->instance(TalkRoom::class, new TalkRoom($this->token));

        try {
            $response = $agent
                ->inMainThread($chat->summary, $chat->summarized_until)
                ->allowWebFetch($prompt, array_keys($providers))
                ->viaTalk()
                ->prompt($prompt, $images, provider: $providers, timeout: (int) config('assistant-mcp-engine.talk.model_timeout', 180));

            // A job never stops in the middle: an unfinished answer is carried on from the steps already done.
            [$response, $unfinished] = CarryOn::run(
                $response,
                fn (AgentResponse $response): string => ToolRecord::answer($response),
                fn (string $carry): AgentResponse => $agent->continue($agent->currentConversation() ?? $response->conversationId, as: $chat)
                    ->prompt($carry, provider: $providers, timeout: (int) config('assistant-mcp-engine.talk.model_timeout', 180)),
                $agent->maxSteps(),
            );
        } catch (Throwable $exception) {
            $agent->keepUnanswered($prompt, $images, $since);

            throw $exception;
        } finally {
            app()->forgetInstance(TalkRoom::class);
        }

        $chat->adopt($response->conversationId);

        // Where this Talk conversation last wrote, for the record; the thread itself is the main one.
        $link->update(['conversation_id' => $response->conversationId ?? $link->conversation_id]);

        // Still unfinished: one plain line, never a silence nor a half answer.
        $answer = $unfinished !== null
            ? __($unfinished === CarryOn::STEPS ? 'talk.too_long' : 'talk.answer_cut', locale: $user->locale)
            : (ToolRecord::answer($response) ?: __('talk.empty_answer', locale: $user->locale));
        $bot->send($this->token, $answer, $this->quoteIfOvertaken($bot));
    }

    /** The user the assistant's Talk bot speaks for, the host app's own model. */
    private static function speaksFor(?Assistant $assistant): ?AssistantUser
    {
        return config('auth.providers.users.model')::find($assistant?->options['talk']['user_id'] ?? null);
    }

    /**
     * The message to quote in the answer: only when another message was written in the conversation
     * after it, so the answer says what it answers.
     */
    private function quoteIfOvertaken(TalkBot $bot): ?int
    {
        return $this->replyTo !== null && $bot->latestMessage($this->token) > $this->replyTo ? $this->replyTo : null;
    }

    /**
     * The shared photos as Nextcloud previews, read with the assistant's Nextcloud account (a
     * participant of the conversation), and the names of the files left unread: not an image, no
     * preview, beyond MAX_PHOTOS, or unreadable. Each preview reaches the model the way every image
     * does, through AssistantImages.
     *
     * @return array{0: list<StoredImage>, 1: list<string>}
     */
    private function readPhotos(Assistant $assistant): array
    {
        $files = AssistantFiles::for($assistant);
        $images = [];
        $notRead = [];

        foreach ($this->files as $file) {
            if (str_starts_with($file['mimetype'], 'audio/')) {
                continue;
            }

            if (! $files || ! str_starts_with($file['mimetype'], 'image/') || ! $file['preview'] || count($images) >= self::MAX_PHOTOS) {
                $notRead[] = $file['name'];

                continue;
            }

            try {
                [$contents, $type] = $files->preview($file['id']);
                $image = AssistantImages::keep($contents, $type, "talk/{$assistant->id}");
            } catch (Throwable) {
                $image = null;
            }

            if ($image === null) {
                $notRead[] = $file['name'];
            } else {
                $images[] = $image;
            }
        }

        return [$images, $notRead];
    }

    /** The person waits on their phone: a failed turn says so in the conversation. */
    public function failed(Throwable $exception): void
    {
        $assistant = Assistant::find($this->assistantId);
        $bot = $assistant ? TalkBot::for($assistant) : null;
        $locale = self::speaksFor($assistant)?->locale;

        rescue(fn () => $bot?->send($this->token, __('talk.failed', locale: $locale), $this->quoteIfOvertaken($bot)), report: false);
    }
}
