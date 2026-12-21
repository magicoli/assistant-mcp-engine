<?php

namespace Magicoli\AssistantMcpEngine\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Files\Image;
use Laravel\Ai\Files\StoredImage;
use Magicoli\AssistantMcpEngine\Ai\Agents\PersonalAssistant;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantChat;
use Magicoli\AssistantMcpEngine\Models\AssistantTalkConversation;
use Magicoli\AssistantMcpEngine\Support\Ai\ConversationCompactor;
use Magicoli\AssistantMcpEngine\Support\Ai\ResolveAiModel;
use Magicoli\AssistantMcpEngine\Support\AssistantFiles;
use Magicoli\AssistantMcpEngine\Support\Talk\TalkBot;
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
        $providers = ResolveAiModel::chain($user, $assistant);
        $prompt = '[talk] '.($this->message !== '' ? $this->message : __('talk.photos_only', locale: $user->locale));
        $main = $chat->mainConversationId();
        ConversationCompactor::compact($chat, $main, $providers);

        $agent = new PersonalAssistant($user, $assistant);
        $main ? $agent->continue($main, as: $chat) : $agent->forParticipant($chat);

        $response = $agent
            ->inMainThread($chat->summary, $chat->summarized_until)
            ->allowWebFetch($prompt, array_keys($providers))
            ->viaTalk()
            ->prompt($prompt, $images, provider: $providers);

        $chat->adopt($response->conversationId);

        // Where this Talk conversation last wrote, for the record; the thread itself is the main one.
        $link->update(['conversation_id' => $response->conversationId ?? $link->conversation_id]);

        $bot->send($this->token, trim((string) $response->text) ?: __('talk.empty_answer', locale: $user->locale), $this->quoteIfOvertaken($bot));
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

    /** The private disk the photos' previews are kept on: the conversation keeps a reference to them. */
    public const PHOTOS_DISK = 'local';

    /**
     * The shared photos as Nextcloud previews, read with the assistant's Nextcloud account (a
     * participant of the conversation), and the names of the files left unread: not an image, no
     * preview, beyond MAX_PHOTOS, or unreadable. Each preview is kept on PHOTOS_DISK and attached as
     * a stored image, so the conversation stores its reference rather than its bytes, and laravel/ai
     * reads it back when the history is replayed.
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
                $path = "talk-photos/{$assistant->id}/{$file['id']}.".(explode('/', $type)[1] ?? 'jpg');
                Storage::disk(self::PHOTOS_DISK)->put($path, $contents);
                $images[] = Image::fromStorage($path, self::PHOTOS_DISK);
            } catch (Throwable) {
                $notRead[] = $file['name'];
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
