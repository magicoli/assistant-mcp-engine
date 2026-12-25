<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Flex;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Markdown;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Str;
use Laravel\Ai\AiManager;
use Laravel\Ai\Enums\MessageStatus;
use Laravel\Ai\Files\StoredImage;
use Laravel\Ai\Models\ConversationMessage;
use Laravel\Ai\Responses\QueuedAgentResponse;
use Livewire\Attributes\Renderless;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Magicoli\AssistantMcpEngine\Ai\Agents\PersonalAssistant;
use Magicoli\AssistantMcpEngine\Ai\InWorld\InWorldMessage;
use Magicoli\AssistantMcpEngine\Jobs\Ai\ClassifyingBroadcastAgent;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAiModelOption;
use Magicoli\AssistantMcpEngine\Models\AssistantChat;
use Magicoli\AssistantMcpEngine\Support\Ai\AssistantImages;
use Magicoli\AssistantMcpEngine\Support\Ai\ConversationCompactor;
use Magicoli\AssistantMcpEngine\Support\Ai\ModelScope;
use Magicoli\AssistantMcpEngine\Support\Ai\ResolveAiModel;
use Magicoli\AssistantMcpEngine\Support\Ai\ToolRecord;
use Magicoli\AssistantMcpEngine\Support\AiProviderOptions;
use Throwable;

/**
 * The in-app chat, counterpart of the external MCP surface (see App\Ai\Agents\PersonalAssistant). A
 * turn is dispatched with broadcastOnQueue() rather than run inline, so the request returns at once:
 * the queue worker streams progress over a private Reverb channel (routes/channels.php), consumed
 * through Livewire's Echo integration (getListeners()).
 *
 * The conversation id is only known once the worker has finished the turn, so the channel is scoped
 * to user and assistant, not to one conversation; onConversationReady() picks the id up from a custom
 * event broadcast at the end of the turn.
 */
class Chat extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'ri-chat-ai-3-line';

    protected string $view = 'filament.app.pages.chat';

    public ?array $data = [];

    /** @var array<int, array{role: 'user'|'assistant'|'note', content: string}> */
    public array $transcript = [];

    public ?string $conversationId = null;

    /** The model the most recent response actually came from — see getProviderLabel(). */
    public ?string $lastModel = null;

    /** Drives the disabled state on the textarea/send button, and the in-progress bubble. */
    public bool $streaming = false;

    /** The in-progress assistant reply, patched live via wire:stream as text_delta events arrive. */
    public string $pendingText = '';

    /** @var array<string, array{name: string, status: string}> keyed by tool_id */
    public array $activeToolCalls = [];

    /** When the turn in flight was sent: its stored answer is the first one since then. */
    public ?string $turnStartedAt = null;

    /** The live stream ended, but the stored turn has not been read back yet. */
    public bool $syncPending = false;

    /** A turn with no stored answer after this long is reported failed. */
    public const MAX_TURN_SECONDS = 20 * 60;

    public function getTitle(): string
    {
        return __('chat.title');
    }

    public static function getNavigationLabel(): string
    {
        return __('chat.title');
    }

    public function mount(): void
    {
        $this->form->fill();
        $this->openMainThread();
    }

    /**
     * Opens the person's main thread with this assistant (see AssistantChat), the one Talk and their
     * avatar's IMs continue too; startNewConversation() starts a topic of its own. The participant is
     * the user with this assistant, never the user alone.
     */
    public function openMainThread(): void
    {
        if ($this->streaming) {
            return;
        }

        $this->startNewConversation();

        if (! $conversationId = $this->getAssistantChat()->mainConversationId()) {
            return;
        }

        $this->conversationId = $conversationId;
        $this->transcript = $this->storedTranscript($conversationId);
    }

    /**
     * One stored row per turn, its content being the whole reply as it was streamed, rather than
     * agent->messages(), which splits a turn into one message per generation step. A failed turn
     * is left out, as it was when it failed live (see onStreamFailed()).
     *
     * @return array<int, array{role: 'user'|'assistant'|'note', content: string}>
     */
    private function storedTranscript(string $conversationId): array
    {
        return ConversationMessage::query()
            ->where('conversation_id', $conversationId)
            ->where('status', MessageStatus::Completed)
            ->orderBy('id')
            ->get(['role', 'content'])
            ->flatMap(fn (ConversationMessage $message): array => $this->entries($message->role, (string) $message->content))
            ->all();
    }

    /**
     * A stored message as the transcript shows it: a connector note, its own or after someone's
     * words, stands apart from them.
     *
     * @return array<int, array{role: string, content: string}>
     */
    private function entries(string $role, string $content): array
    {
        $header = InWorldMessage::NOTE_HEADER."\n";

        if ($role === 'user' && str_starts_with($content, $header)) {
            return [['role' => 'note', 'content' => Str::after($content, $header)]];
        }

        if ($role !== 'user' || ! str_contains($content, "\n\n".$header)) {
            return [['role' => $role, 'content' => $content]];
        }

        return [
            ['role' => 'user', 'content' => Str::beforeLast($content, "\n\n".$header)],
            ['role' => 'note', 'content' => Str::afterLast($content, "\n\n".$header)],
        ];
    }

    /**
     * A new topic, apart from the main thread (see openMainThread()).
     */
    public function startNewConversation(): void
    {
        if ($this->streaming) {
            return;
        }

        $this->conversationId = null;
        $this->transcript = [];
        $this->pendingText = '';
        $this->activeToolCalls = [];
        $this->lastModel = null;
        $this->data['model_option_id'] = null;
    }

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('mainThread')
                ->label(__('chat.main_thread'))
                ->icon('ri-chat-history-line')
                ->color('gray')
                ->visible(fn (): bool => filled($main = $this->getAssistantChat()->main_conversation_id) && $this->conversationId !== $main)
                ->disabled(fn (): bool => $this->streaming)
                ->action('openMainThread'),
            Action::make('newConversation')
                ->label(__('chat.new_conversation'))
                ->icon('ri-add-line')
                ->color('gray')
                ->disabled(fn (): bool => $this->streaming)
                ->action('startNewConversation'),
        ];
    }

    public function getProviderLabel(): string
    {
        [$provider] = $this->resolvedProviderAndModel();

        return AiProviderOptions::options()[$provider] ?? $provider;
    }

    public function getUserName(): string
    {
        return auth()->user()?->name ?: __('chat.you');
    }

    public function getUserAvatarUrl(): string
    {
        return Filament::getUserAvatarUrl(auth()->user());
    }

    public function getAssistantName(): string
    {
        return $this->getAssistant()?->name ?: __('chat.assistant');
    }

    public function getAssistantAvatarUrl(): ?string
    {
        return ($assistant = $this->getAssistant()) ? Filament::getTenantAvatarUrl($assistant) : null;
    }

    private function getAssistant(): ?Assistant
    {
        return Filament::getTenant();
    }

    private function getAssistantChat(): AssistantChat
    {
        return AssistantChat::between(auth()->user(), $this->getAssistant());
    }

    /**
     * The model a message sent now would use, in priority order: $lastModel when a reply has confirmed
     * it, the conversation's picker when the person chose one, else resolvedProviderAndModel()'s cascade
     * (assistant or user override, else the app default), else the provider's own default model.
     */
    public function getModel(): ?string
    {
        if ($this->lastModel) {
            return $this->lastModel;
        }

        [$provider, $model] = $this->resolvedProviderAndModel();

        if ($model) {
            return $model;
        }

        try {
            return app(AiManager::class)->textProvider($provider)->defaultTextModel();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The picker below the textarea (see form()) if something was chosen for this conversation, else
     * ResolveAiModel's assistant/user/app cascade.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function resolvedProviderAndModel(): array
    {
        if ($option = $this->selectedModelOption()) {
            return [$option->provider, $option->model];
        }

        return ResolveAiModel::default(auth()->user(), $this->getAssistant(), ModelScope::Chat);
    }

    /**
     * Read straight from $this->data — the form's own bound state array — rather than
     * $this->form->getState(), which would also run 'message''s own required() validation on
     * every render (getProviderLabel()/getModel() are called from the header, not just send()).
     */
    private function selectedModelOption(): ?AssistantAiModelOption
    {
        $id = $this->data['model_option_id'] ?? null;

        return $id ? AssistantAiModelOption::find($id) : null;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Textarea::make('message')
                    ->label(__('chat.message'))
                    ->hiddenLabel()
                    ->placeholder(__('chat.message'))
                    ->required(fn (Get $get): bool => blank($get('images')))
                    ->rows(2)
                    ->autosize()
                    ->disabled(fn (): bool => $this->streaming)
                    // Enter sends, Shift+Enter inserts a newline. $wire.streaming guards client-side too: wire:stream()
                    // patches the DOM without a full re-render, so the server-side disabled() only applies at the renders
                    // that happen (send(), stream_end, stream_failed).
                    ->extraInputAttributes([
                        'x-on:keydown.enter' => 'if (!$event.shiftKey && !$wire.streaming) { $event.preventDefault(); $wire.send(); }',
                    ]),
                // Up to four images, picked, dropped or pasted: kept in the form until sent (see send()).
                FileUpload::make('images')
                    ->hiddenLabel()
                    ->placeholder(__('chat.images'))
                    ->image()
                    ->multiple()
                    ->maxFiles(AssistantImages::MAX_AT_ONCE)
                    ->maxSize((int) (AssistantImages::MAX_BYTES / 1024))
                    ->pasteable()
                    ->storeFiles(false)
                    ->disabled(fn (): bool => $this->streaming),
                // No Send button, Enter submits. Flex + grow(false) sizes the field to its content, right-aligned
                // with alignEnd().
                Flex::make([
                    // A per-conversation override, not a saved preference — resets to the
                    // resolved default (see resolvedProviderAndModel()) every fresh page load.
                    // The list itself is app-wide (AssistantAiModelOption isn't tenant-scoped — every
                    // assistant picks from the same admin-curated set); the default/failover
                    // rows are always in it regardless of their own is_available.
                    Select::make('model_option_id')
                        ->grow(false)
                        ->hiddenLabel()
                        ->placeholder(fn (): string => __('chat.model_default', ['model' => $this->getProviderLabel().'/'.($this->getModel() ?? '?')]))
                        ->options(fn (): array => AssistantAiModelOption::availableForAssistants()->get()
                            ->mapWithKeys(fn (AssistantAiModelOption $option): array => [
                                $option->id => match (true) {
                                    $option->is_default => __('chat.model_option_default', ['label' => $option->display_label]),
                                    $option->is_failover => __('chat.model_option_failover', ['label' => $option->display_label]),
                                    default => $option->display_label,
                                },
                            ])->all())
                        ->native(false)
                        ->live()
                        ->disabled(fn (): bool => $this->streaming),
                ])->alignEnd(),
            ])
            ->statePath('data');
    }

    public function send(): void
    {
        $state = $this->form->getState();
        $message = trim((string) ($state['message'] ?? ''));
        $uploads = array_values(array_filter((array) ($state['images'] ?? []), fn (mixed $file): bool => $file instanceof TemporaryUploadedFile));

        if (($message === '' && $uploads === []) || $this->streaming) {
            return;
        }

        $images = collect($uploads)
            ->map(fn (TemporaryUploadedFile $file): ?StoredImage => AssistantImages::keep($file->get(), (string) $file->getMimeType(), 'web/'.$this->getAssistant()?->getKey()))
            ->filter()
            ->values()
            ->all();
        $message = $message !== '' ? $message : __('chat.images_only');

        $chat = $this->getAssistantChat();

        // $conversationId comes back from the browser: laravel/ai continues any id it is given.
        abort_if(filled($this->conversationId) && ! $chat->owns($this->conversationId), 403);

        $this->transcript[] = ['role' => 'user', 'content' => $message];
        $this->pendingText = '';
        $this->activeToolCalls = [];
        $this->streaming = true;
        $this->syncPending = false;
        $this->turnStartedAt = now()->toIso8601String();

        // Captured explicitly, not left to the agent's own Filament::getTenant()/auth()->user()
        // fallback: this whole turn is about to run inside a queue worker (see
        // PersonalAssistant's own constructor docblock), where neither facade resolves anything.
        $limits = ResolveAiModel::limits($this->getAssistant(), ModelScope::Chat);
        $agent = (new PersonalAssistant(auth()->user(), $this->getAssistant()))->limitOutput($limits['output']);
        $providers = $this->providersWithFailover();
        $channels = $this->channels();

        $configuredAgent = $agent->continueOrStart($this->conversationId, as: $chat)
            ->allowWebFetch($message, array_keys($providers));

        // A turn of the main thread, or the very first conversation, which becomes it.
        $main = $chat->mainConversationId();

        if ($this->conversationId === $main) {
            ConversationCompactor::compact($chat, $main, ResolveAiModel::summary($providers, auth()->user(), $this->getAssistant(), ModelScope::Chat), $this->getAssistant(), $limits['input']);
            $configuredAgent->inMainThread($chat->summary, $chat->summarized_until);
        }

        // Not ->broadcastOnQueue(): it dispatches laravel/ai's own BroadcastAgent, whose failed() drops the
        // real exception (see ClassifyingBroadcastAgent). Same constructor and QueuedAgentResponse wrapper, so
        // the ->then() below is unaffected.
        //
        // $providers is a keyed array (['mistral' => 'mistral-medium-...', 'openai' => null, ...]) so that
        // laravel/ai fails over on a rate limit or an outage: each fallback provider uses its own default
        // model (null), never the chosen provider's model string.
        $queued = new QueuedAgentResponse(
            ClassifyingBroadcastAgent::dispatch($configuredAgent, $message, $channels, $images, $providers, null)
        );

        // Runs in the queue worker once the stream has drained, the one place the conversationId is known
        // (see class docblock). Announced over the same channel(s), since no stream event carries it.
        //
        // static: a non-static closure binds $this (this whole Livewire page), which SerializableClosure would
        // serialize into the job payload and corrupt it. Only $channels travels with the job.
        $chatId = $chat->getKey();

        $queued->then(static function ($response) use ($channels, $chatId): void {
            // The person's first conversation with the assistant becomes their main thread.
            AssistantChat::find($chatId)?->adopt($response->conversationId);

            if ($response->conversationId !== null) {
                Broadcast::on($channels)
                    ->as('conversation_ready')
                    ->with(['conversation_id' => $response->conversationId])
                    ->sendNow();
            }
        });

        // fill() resets every field, model_option_id included — but that one is a
        // per-CONVERSATION choice (see its own docblock in form()), not a per-message one, so
        // it survives the reset that clears the message textarea.
        $selectedModelOptionId = $this->data['model_option_id'] ?? null;
        $this->form->fill();
        $this->data['model_option_id'] = $selectedModelOptionId;
    }

    /**
     * The resolved provider/model first (the per-conversation picker, else ResolveAiModel's cascade), then
     * the app's designated failover (AssistantAiModelOption::failoverOption(), via
     * ResolveAiModel::failover()) when configured and not the same provider as the primary. Only a rate
     * limit or an outage on the primary reaches it.
     *
     * @return array<string, ?string>
     */
    private function providersWithFailover(): array
    {
        return ResolveAiModel::chain(auth()->user(), $this->getAssistant(), $this->resolvedProviderAndModel(), ModelScope::Chat);
    }

    /**
     * Bare channel name (Echo adds the "private-" prefix). Shared by channels() (server-side dispatch),
     * getListeners() and the Blade view's window.chatStreamBuffer() Echo subscription.
     */
    public function getChannelName(): string
    {
        return 'chat.'.$this->getAssistant()->getKey().'.'.auth()->id();
    }

    /**
     * @return array<int, PrivateChannel>
     */
    protected function channels(): array
    {
        return [new PrivateChannel($this->getChannelName())];
    }

    /**
     * Dynamic per-tenant channel name, hence not a static #[On(...)] attribute.
     *
     * Event names are dot-prefixed: StreamEvent::broadcast() sends a plain string, not an event class, and
     * without the dot Echo listens for "App.Events.text_delta" instead.
     *
     * text_delta, stream_end and stream_failed are not listed: window.chatStreamBuffer()
     * (resources/js/app.js, wired in the Blade view) handles them against window.Echo. A turn emits dozens
     * of deltas a second, and one Livewire round trip each exceeds the per-request call limit; the buffer
     * flushes its 150 ms of text before calling onStreamEnd() or onStreamFailed().
     *
     * @return array<string, string>
     */
    public function getListeners(): array
    {
        $channel = $this->getChannelName();

        return [
            "echo-private:{$channel},.stream_start" => 'onStreamStart',
            "echo-private:{$channel},.tool_call" => 'onToolCall',
            "echo-private:{$channel},.conversation_ready" => 'onConversationReady',
        ];
    }

    /**
     * @param  array{provider?: string, model?: string}  $event
     */
    public function onStreamStart(array $event): void
    {
        if (filled($event['model'] ?? null)) {
            $this->lastModel = $event['model'];
        }
    }

    /**
     * Called from the Blade view's window.chatStreamBuffer(), not through getListeners().
     * $event['delta'] is a batched chunk (everything accumulated since the last flush).
     *
     * #[Renderless]: a batch every ~150 ms would otherwise re-render the whole component and make the
     * provider line and the message field jump; $this->stream() updates the one element that changes.
     *
     * @param  array{delta?: string}  $event
     */
    #[Renderless]
    public function onTextDelta(array $event): void
    {
        $this->pendingText .= $event['delta'] ?? '';

        // ->toHtml(), not the Markdown instance: Livewire's stream() does not cast its content to a string,
        // and json_encode() would serialize the object to "{}", rendered as "[object Object]".
        $this->stream(to: 'assistant-message', content: Markdown::block(ToolRecord::strip($this->pendingText))->toHtml(), replace: true);
    }

    /**
     * #[Renderless] (see onTextDelta()): patches its own wire:stream target explicitly, since no render
     * picks up the $activeToolCalls change.
     *
     * @param  array{tool_id?: string, tool_name?: string}  $event
     */
    #[Renderless]
    public function onToolCall(array $event): void
    {
        if (! filled($toolId = $event['tool_id'] ?? null)) {
            return;
        }

        $this->activeToolCalls[$toolId] = [
            'name' => $event['tool_name'] ?? $toolId,
            'status' => 'running',
        ];

        $this->stream(
            to: 'tool-indicator',
            content: view('filament.app.pages.chat.tool-indicator', ['activeToolCalls' => $this->activeToolCalls])->render(),
            replace: true,
        );
    }

    /**
     * ToolResult is never broadcast (see PersonalAssistant), so the indicator of a finished tool call
     * clears on whatever arrives next: another tool_call, resumed text, or the end of the turn. Called
     * from window.chatStreamBuffer(), not through getListeners().
     *
     * @param  array{reason?: string}  $event
     */
    public function onStreamEnd(array $event): void
    {
        $this->transcript[] = ['role' => 'assistant', 'content' => ToolRecord::strip($this->pendingText)];
        $this->pendingText = '';
        $this->activeToolCalls = [];
        $this->streaming = false;
        // What streamed live may miss text: the stored turn replaces it once it is read back.
        $this->syncPending = true;
        $this->syncStoredTurn();
    }

    /**
     * The synthetic Error event of ClassifyingBroadcastAgent::failed(), fired on any uncaught exception in
     * the queue worker (the job's $tries is 1). 'metadata.reason' (see ClassifyAiException) selects a
     * translated message for a recognised provider failure (rate limit, overload, no credits, bad
     * credentials), the generic one otherwise. Called from window.chatStreamBuffer() and from
     * refreshTurn(), when no answer was stored after MAX_TURN_SECONDS.
     *
     * @param  array{message?: string, metadata?: array{reason?: ?string}}  $event
     */
    public function onStreamFailed(array $event): void
    {
        $this->streaming = false;
        $this->syncPending = false;
        $this->activeToolCalls = [];
        // Discarded, not kept as a transcript entry: the conversation stores this turn as
        // failed, and a resumed transcript leaves failed turns out too.
        $this->pendingText = '';

        $reason = $event['metadata']['reason'] ?? null;

        Notification::make()
            ->title(__(match ($reason) {
                'rate_limited' => 'chat.stream_failed_rate_limited',
                'provider_overloaded' => 'chat.stream_failed_provider_overloaded',
                'insufficient_credits' => 'chat.stream_failed_insufficient_credits',
                'auth_failed' => 'chat.stream_failed_auth_failed',
                default => 'chat.stream_failed',
            }))
            ->danger()
            ->send();
    }

    /**
     * Sent once the turn is stored: the moment to read it back.
     *
     * @param  array{conversation_id?: string}  $event
     */
    public function onConversationReady(array $event): void
    {
        $this->conversationId ??= $event['conversation_id'] ?? null;

        if (! $this->syncStoredTurn()) {
            $this->skipRender();
        }
    }

    /**
     * Polled by the page (wire:poll) while a turn is in flight or not read back yet: the stored
     * conversation is the truth, whatever live events reached the browser. A WebSocket that
     * dropped or reconnected loses the events sent meanwhile, and nothing replays them.
     */
    public function refreshTurn(): void
    {
        if ($this->syncStoredTurn()) {
            return;
        }

        if (($this->streaming || $this->syncPending) && $this->turnStartedAt
            && now()->diffInSeconds($this->turnStartedAt, absolute: true) > self::MAX_TURN_SECONDS) {
            $this->streaming ? $this->onStreamFailed(['message' => 'No answer was stored.']) : $this->syncPending = false;

            return;
        }

        $this->skipRender();
    }

    /**
     * Shows the turn in flight from the stored conversation once its answer is stored: the
     * transcript as stored, or a failure notice for a turn stored as failed.
     *
     * @return bool whether a stored answer was found
     */
    private function syncStoredTurn(): bool
    {
        if ((! $this->streaming && ! $this->syncPending) || ! $this->turnStartedAt) {
            return false;
        }

        $chat = $this->getAssistantChat();
        $answer = ConversationMessage::query()
            ->where('participant_type', $chat->getMorphClass())
            ->where('participant_id', $chat->getKey())
            ->where('role', 'assistant')
            ->where('created_at', '>=', Carbon::parse($this->turnStartedAt))
            ->latest('id')
            ->first(['conversation_id', 'status']);

        if (! $answer) {
            return false;
        }

        $wasStreaming = $this->streaming;
        $this->conversationId = $answer->conversation_id;
        $this->transcript = $this->storedTranscript($answer->conversation_id);
        $this->streaming = false;
        $this->syncPending = false;
        $this->pendingText = '';
        $this->activeToolCalls = [];

        if ($wasStreaming && $answer->status === MessageStatus::Failed) {
            Notification::make()->title(__('chat.stream_failed'))->danger()->send();
        }

        return true;
    }
}
