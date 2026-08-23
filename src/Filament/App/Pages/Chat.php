<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Flex;
use Filament\Schemas\Schema;
use Filament\Support\Markdown;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Support\Facades\Broadcast;
use Laravel\Ai\AiManager;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\MessageRole;
use Laravel\Ai\Responses\QueuedAgentResponse;
use Livewire\Attributes\Renderless;
use Magicoli\AssistantMcpEngine\Ai\Agents\PersonalAssistant;
use Magicoli\AssistantMcpEngine\Jobs\Ai\ClassifyingBroadcastAgent;
use Magicoli\AssistantMcpEngine\Models\AssistantAiModelOption;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Support\Ai\ResolveAiModel;
use Magicoli\AssistantMcpEngine\Support\AiProviderOptions;
use Throwable;

/**
 * The in-app counterpart to the external MCP surface — see PLAN.md and
 * App\Ai\Agents\PersonalAssistant. A turn is dispatched via broadcastOnQueue() rather than run
 * inline: the LLM call (plus any tool calls along the way) used to block the whole Livewire
 * request, which is what caused recurring 504s on anything but a trivial reply — see twt-58.
 * The queue worker streams progress back over a private Reverb channel (routes/channels.php),
 * consumed here via Livewire's own Echo integration (getListeners()), so this page's own
 * request returns immediately and the browser gets live text/tool-call updates independently.
 *
 * A stream's own conversationId isn't known until the worker has fully finished the turn (see
 * RememberConversation middleware — it only resolves this after the generator drains), so the
 * channel is scoped to user+assistant, not to one conversation; onConversationReady() picks up
 * the resolved id from a small custom event broadcast once send()'s own then() callback runs
 * inside the worker.
 */
class Chat extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'ri-chat-ai-3-line';

    protected string $view = 'filament.app.pages.chat';

    public ?array $data = [];

    /** @var array<int, array{role: string, content: string}> */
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
        $this->resumeLastConversation();
    }

    /**
     * Reopening the page used to always start from zero, even mid-investigation — confirmed
     * live as a real source of frustration, 2026-08-12 (twt-66). continueLastConversation()
     * (laravel/ai's own RemembersConversations trait) resolves the most recent conversation and
     * loads it back in; a brand new one only starts when startNewConversation() below is used
     * on purpose.
     *
     * Caveat this doesn't introduce but does surface: laravel/ai's own Conversation model scopes
     * a conversation to its participant (here, the user) only — nothing in that schema ties one
     * to a specific assistant/tenant. For a user administering more than one assistant, "last
     * conversation" means the last one with any of them, not just this one.
     */
    private function resumeLastConversation(): void
    {
        $agent = (new PersonalAssistant(auth()->user(), $this->getAssistant()))
            ->continueLastConversation(auth()->user());

        if (! $conversationId = $agent->currentConversation()) {
            return;
        }

        $this->conversationId = $conversationId;

        $this->transcript = collect($agent->messages())
            ->reject(fn (Message $message): bool => $message->role === MessageRole::ToolResult)
            ->map(fn (Message $message): array => [
                'role' => $message->role->value,
                'content' => (string) $message->content,
            ])
            ->all();
    }

    /**
     * The explicit opt-out from resumeLastConversation()'s own default — starting fresh is now
     * a deliberate action instead of the only thing a page load could ever do.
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

    /**
     * The model a message sent right now would use, in priority order: $lastModel if a reply
     * has already confirmed it; the per-conversation picker below the textarea, if the person
     * chose one; otherwise resolvedProviderAndModel()'s own cascade (assistant/user override,
     * else the app's designated default) — or, for a provider left with no explicit model, that
     * provider's own resolved default (config('ai.php')'s providers.*.models.text.default, or
     * the provider driver's own hardcoded fallback — see each Provider class's
     * defaultTextModel()).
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
     * The picker below the textarea (see form()) if something was chosen for this
     * conversation, else ResolveAiModel's own assistant/user/app cascade.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function resolvedProviderAndModel(): array
    {
        if ($option = $this->selectedModelOption()) {
            return [$option->provider, $option->model];
        }

        return ResolveAiModel::default(auth()->user(), $this->getAssistant());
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
                    ->required()
                    ->rows(2)
                    ->autosize()
                    ->disabled(fn (): bool => $this->streaming)
                    // Enter sends, Shift+Enter still inserts a newline (left to the browser's
                    // own default) — the usual chat convention. $wire.streaming as a client-side
                    // guard too: wire:stream() patches the DOM without a full component
                    // re-render, so the server-side disabled() above only takes effect at the
                    // renders that actually happen (send(), stream_end, stream_failed).
                    ->extraInputAttributes([
                        'x-on:keydown.enter' => 'if (!$event.shiftKey && !$wire.streaming) { $event.preventDefault(); $wire.send(); }',
                    ]),
                // No visible Send button: Enter already submits (see the textarea's own
                // x-on:keydown.enter above) — a second, redundant control just for that isn't
                // worth the row. Flex + grow(false), Filament's own documented mechanism for a
                // field sized to its own content instead of stretching full-width (a Grid
                // column is still a container fraction, not a content width — same problem,
                // different number) — right-aligned via alignEnd(), room here for other
                // secondary, equally compact settings later.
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
        $message = trim((string) ($this->form->getState()['message'] ?? ''));

        if ($message === '' || $this->streaming) {
            return;
        }

        $this->transcript[] = ['role' => 'user', 'content' => $message];
        $this->pendingText = '';
        $this->activeToolCalls = [];
        $this->streaming = true;

        // Captured explicitly, not left to the agent's own Filament::getTenant()/auth()->user()
        // fallback: this whole turn is about to run inside a queue worker (see
        // PersonalAssistant's own constructor docblock), where neither facade resolves anything.
        $agent = new PersonalAssistant(auth()->user(), $this->getAssistant());
        $providers = $this->providersWithFailover();
        $channels = $this->channels();

        $configuredAgent = filled($this->conversationId)
            ? $agent->continue($this->conversationId, as: auth()->user())
            : $agent->forUser(auth()->user());

        // Not ->broadcastOnQueue(): that convenience method always dispatches laravel/ai's own
        // BroadcastAgent, whose failed() discards the real exception on any failure (rate
        // limit, provider outage, bad credentials...) and shows one hardcoded generic message
        // regardless of what happened — see ClassifyingBroadcastAgent's own docblock. Same
        // constructor signature, same QueuedAgentResponse wrapper (its own constructor is
        // public precisely to allow this), so ->then()/everything below is unaffected.
        //
        // $providers, not the plain configured provider/model pair: a keyed array
        // (['mistral' => 'mistral-medium-...', 'openai' => null, ...]) is how laravel/ai's own
        // failover works (Promptable::iterateProvidersWithFailover()) — a rate limit or
        // provider outage (both FailoverableException) on the first one falls through to the
        // next automatically, each using ITS OWN default model (null), never the chosen
        // provider's model string reused on a provider it doesn't apply to.
        $queued = new QueuedAgentResponse(
            ClassifyingBroadcastAgent::dispatch($configuredAgent, $message, $channels, [], $providers, null)
        );

        // Runs inside the queue worker, once the stream has fully drained — the one place the
        // resolved conversationId is actually known (see class docblock). Announced back over
        // the same channel(s) rather than expected in any stream event, since none carry it.
        //
        // static: a plain (non-static) closure defined inside an instance method implicitly
        // binds $this — here, this whole Livewire/Filament page component — even though the
        // body never references it. SerializableClosure then has to serialize that entire
        // object graph into the job's queued payload, which isn't safely serializable and
        // produces a corrupt payload (surfaces as InvalidSignatureException on the worker
        // side, regardless of which queue runner reads it back). static prevents the capture;
        // only $channels (plain PrivateChannel objects) needs to travel with the job.
        $queued->then(static function ($response) use ($channels): void {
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
     * The resolved provider/model first (the per-conversation picker if one was chosen, else
     * ResolveAiModel's own assistant/user/app cascade) — then the app's own designated
     * failover row (AssistantAiModelOption::failoverOption(), via ResolveAiModel::failover()), if one is
     * configured and isn't the same provider as the primary. Only a rate limit or provider
     * outage on the primary ever reaches it; anything else fails outright, same as today.
     *
     * @return array<string, ?string>
     */
    private function providersWithFailover(): array
    {
        [$primaryProvider, $primaryModel] = $this->resolvedProviderAndModel();
        $providers = [$primaryProvider => $primaryModel];

        $failover = ResolveAiModel::failover(auth()->user(), $this->getAssistant());

        if ($failover && $failover[0] !== $primaryProvider) {
            $providers[$failover[0]] = $failover[1];
        }

        return $providers;
    }

    /**
     * Bare channel name (no "private-" prefix — Echo adds that itself). Shared by channels()
     * (server-side dispatch), getListeners() (Livewire's own low-frequency events), and the
     * Blade view (window.chatStreamBuffer()'s own direct Echo subscription for text_delta,
     * stream_end and stream_failed — see getListeners()'s own docblock for why those bypass
     * Livewire's native wiring).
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
     * Dynamic per-tenant channel name, so this can't be a static #[On(...)] attribute.
     *
     * Every event name below is dot-prefixed — required whenever the broadcast name isn't a
     * real PHP event class (see StreamEvent::broadcast(), which sends ->as($this->type()), a
     * plain string like "text_delta", never a class). Without the leading dot, Laravel Echo's
     * own EventFormatter treats the name as a class basename and silently listens for
     * "App.Events.text_delta" instead — the actual "text_delta" the server sends never
     * matches, so every event gets dropped client-side with no visible error at all. Confirmed
     * live: this was the whole cause of a turn completing successfully server-side while the
     * chat UI showed nothing.
     *
     * text_delta, stream_end and stream_failed are deliberately NOT listed here — see
     * resources/js/app.js's own window.chatStreamBuffer(), which the Blade view wires up
     * directly against window.Echo instead. text_delta is excluded because a turn can emit
     * dozens of tiny deltas a second; routing each one through a full Livewire round trip like
     * every other event here blew straight through Livewire's own per-request method-call
     * limit (confirmed live: TooManyCallsException), aborting the request mid-flight and
     * producing both the flickering and a garbled final reply. stream_end/stream_failed are
     * excluded for a different reason: wiring them through this native mechanism races against
     * text_delta's own 150ms client-side buffering — whichever fires first wins, and a turn
     * ending while the last chunk still sat in that buffer lost it for good (confirmed live:
     * replies missing text from either end). chatStreamBuffer() now flushes that buffer and
     * awaits its completion before calling onStreamEnd()/onStreamFailed() itself, guaranteeing
     * the ordering that this listener array can't.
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
     * Called directly from the Blade view's window.chatStreamBuffer(), not via getListeners()
     * — see that method's own docblock. $event['delta'] here is a batched chunk (everything
     * accumulated since the last flush), not a single raw text_delta event.
     *
     * #[Renderless]: without it, each throttled batch still did a full component re-render —
     * every ~150ms during an active reply — which is what caused the provider line and the
     * message field to visibly jump as the rest of the page kept getting re-diffed around the
     * one element that actually needed to change. $this->stream() below already handles that
     * one element directly; nothing else on the page needs touching for this event.
     *
     * @param  array{delta?: string}  $event
     */
    #[Renderless]
    public function onTextDelta(array $event): void
    {
        $this->pendingText .= $event['delta'] ?? '';

        // ->toHtml(), not the bare Markdown instance: Livewire's stream() never casts its
        // own $content to a string, and Markdown's $text/$isInline are protected — sent
        // as-is, json_encode() serializes it to "{}", which the browser then renders as
        // the literal text "[object Object]" while setting innerHTML. Confirmed live: this
        // was the stray text at the very start of every streamed reply.
        $this->stream(to: 'assistant-message', content: Markdown::block($this->pendingText)->toHtml(), replace: true);
    }

    /**
     * #[Renderless] (see onTextDelta()'s own docblock for why) — this method has to patch its
     * own wire:stream target explicitly, since a Renderless call never triggers the normal
     * render that would otherwise pick up the $activeToolCalls change on its own.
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
     * ToolResult itself is never broadcast (see PersonalAssistant's own
     * #[WithoutBroadcasting] — a mail tool's result can carry a full message body, large
     * enough to risk Reverb's frame-size limit) — the indicator for a finished tool call just
     * clears on whatever arrives next (another tool_call, resumed text, or the turn ending).
     *
     * Called directly from the Blade view's window.chatStreamBuffer(), not via getListeners()
     * — see that method's own docblock for why.
     *
     * @param  array{reason?: string}  $event
     */
    public function onStreamEnd(array $event): void
    {
        $this->transcript[] = ['role' => 'assistant', 'content' => $this->pendingText];
        $this->pendingText = '';
        $this->activeToolCalls = [];
        $this->streaming = false;
    }

    /**
     * ClassifyingBroadcastAgent::failed()'s own synthetic Error event — fired on any uncaught
     * exception inside the queue worker (LLM API failure, tool exception, etc.), since the
     * job's own $tries is 1. 'metadata.reason' (see ClassifyAiException) picks a specific,
     * translated message for a recognised AI-provider failure — rate limit, provider overload,
     * no credits, bad credentials — falling back to the generic one for anything else
     * (a genuine bug, a timeout via timedOut() below, a dropped connection).
     *
     * Called directly from the Blade view's window.chatStreamBuffer(), not via getListeners()
     * — see that method's own docblock for why. Also called directly from timedOut() below.
     *
     * @param  array{message?: string, metadata?: array{reason?: ?string}}  $event
     */
    public function onStreamFailed(array $event): void
    {
        $this->streaming = false;
        $this->activeToolCalls = [];
        // Discarded, not kept as a transcript entry: RememberConversation's own
        // storeAssistantMessage() never ran either, since the pipeline threw before the stream
        // could drain — keeping a truncated bubble here would show something the real
        // conversation history doesn't actually have.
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
     * #[Renderless] — pure bookkeeping, nothing on the page reflects $conversationId directly.
     *
     * @param  array{conversation_id?: string}  $event
     */
    #[Renderless]
    public function onConversationReady(array $event): void
    {
        $this->conversationId ??= $event['conversation_id'] ?? null;
    }

    /**
     * Called client-side (see the Blade view's own watchdog) when no stream event has arrived
     * in a while — covers a dropped WebSocket, which unlike a real pipeline failure never fires
     * onStreamFailed() on its own.
     */
    public function timedOut(): void
    {
        if (! $this->streaming) {
            return;
        }

        $this->onStreamFailed(['message' => 'Timed out waiting for a response.']);
    }
}
