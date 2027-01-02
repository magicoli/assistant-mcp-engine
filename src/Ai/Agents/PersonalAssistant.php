<?php

namespace Magicoli\AssistantMcpEngine\Ai\Agents;

use Illuminate\Support\Str;
use Filament\Facades\Filament;
use Laravel\Ai\AiManager;
use Laravel\Ai\Attributes\CacheInstructions;
use Laravel\Ai\Attributes\CacheToolDefinitions;
use Laravel\Ai\Attributes\RepairToolCalls;
use Laravel\Ai\Attributes\WithoutBroadcasting;
use Laravel\Ai\Concerns\RemembersConversations;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\ConversationStore;
use Laravel\Ai\Contracts\HasMiddleware;
use Laravel\Ai\Contracts\HasProviderOptions;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\MessageRole;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;
use Laravel\Ai\Promptable;
use Laravel\Ai\Providers\Tools\ToolSearch;
use Laravel\Ai\Providers\Tools\WebSearch;
use Laravel\Ai\Streaming\Events\ProviderToolEvent;
use Laravel\Ai\Streaming\Events\ToolResult;
use Laravel\Mcp\Server\Tool;
use Magicoli\AssistantMcpEngine\Ai\InWorld\InWorldMessage;
use Magicoli\AssistantMcpEngine\Ai\Middleware\ShowToolImages;
use Magicoli\AssistantMcpEngine\Ai\Middleware\StopRepeats;
use Magicoli\AssistantMcpEngine\Ai\Middleware\WebSearchAccess;
use Magicoli\AssistantMcpEngine\Ai\Tools\ForgetPerson;
use Magicoli\AssistantMcpEngine\Ai\Tools\RememberPerson;
use Magicoli\AssistantMcpEngine\Ai\Tools\SearchWeb;
use Magicoli\AssistantMcpEngine\Ai\Tools\ShowImage;
use Magicoli\AssistantMcpEngine\Ai\Tools\WebFetch;
use Magicoli\AssistantMcpEngine\Ai\Tasks\CancelTask;
use Magicoli\AssistantMcpEngine\Ai\Tasks\ListTasks;
use Magicoli\AssistantMcpEngine\Ai\Tasks\StartTask;
use Magicoli\AssistantMcpEngine\Ai\Tasks\Wait;
use Magicoli\AssistantMcpEngine\Ai\Tools\AvatarTool;
use Magicoli\AssistantMcpEngine\Ai\Tools\AvatarTools;
use Magicoli\AssistantMcpEngine\Ai\Tools\CallTool;
use Magicoli\AssistantMcpEngine\Ai\Tools\FindTools;
use Magicoli\AssistantMcpEngine\Ai\Tools\McpServerTool;
use Magicoli\AssistantMcpEngine\Ai\Tools\McpServerTools;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Mcp\ToolRegistry;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;
use Magicoli\AssistantMcpEngine\Models\AssistantChat;
use Magicoli\AssistantMcpEngine\Models\AssistantTask;
use Magicoli\AssistantMcpEngine\Models\McpTool;
use Magicoli\AssistantMcpEngine\Support\Ai\AssistantProviderKeys;
use Magicoli\AssistantMcpEngine\Support\Ai\ResolveAiModel;
use Magicoli\AssistantMcpEngine\Support\InstructionsBuilder;
use Magicoli\AssistantMcpEngine\Support\OwnerLinks;
use Magicoli\AssistantMcpEngine\Support\FoundLinks;
use Magicoli\AssistantMcpEngine\Support\WebFetchAccess;
use Stringable;

/**
 * The in-app chat's counterpart to the external MCP surface (routes/ai.php): the same tools, reached
 * from a browser through the MCP server's own Tool instances (which laravel/ai wraps through
 * McpServerTool::supports()) instead of the auth:sanctum HTTP route.
 *
 * ToolResult and ProviderToolEvent are never broadcast: a mail tool's result can carry a whole message
 * body and a web fetch result a whole page, large enough to hit the frame-size limit of the Pusher
 * protocol, and the UI only needs to know that a tool ran.
 */
#[WithoutBroadcasting(ToolResult::class, ProviderToolEvent::class)]
#[CacheInstructions(ttl: self::CACHE_TTL)]
#[CacheToolDefinitions(ttl: self::CACHE_TTL)]
#[RepairToolCalls]
class PersonalAssistant implements Agent, Conversational, HasMiddleware, HasProviderOptions, HasTools
{
    use Promptable, RemembersConversations {
        messages as storedMessages;
        getProvidersAndModels as promptableProvidersAndModels;
    }

    /** One hour, not five minutes: a person often answers several minutes later. */
    public const CACHE_TTL = '1h';

    /** The fewest stored records of the conversation sent with a turn, when it has that many: laravel/ai's own default. */
    public const HISTORY_MIN = 100;

    /** How many records the part sent grows by before its start moves on, all at once. */
    public const HISTORY_STEP = 20;

    /**
     * Both are optional and explicit when given: Filament::getTenant() and auth()->user() resolve nothing
     * in a queue worker, where chat turns run (see the Chat page's send()). Left null only by callers
     * running inside a real request.
     *
     * $inWorld is set for a message an avatar received (see InWorldTurn): $chatUser is then the
     * assistant's owner, not the speaker. $summary sums up the conversation's older messages, and
     * $summarizedUntil is the last message it sums up: the stored messages after it are sent verbatim.
     */
    public function __construct(
        protected ?AssistantUser $chatUser = null,
        protected ?Assistant $chatAssistant = null,
        protected ?InWorldMessage $inWorld = null,
        protected ?string $summary = null,
        protected ?string $summarizedUntil = null,
    ) {}

    /** @var list<string> */
    protected array $webFetchDomains = [];

    /** A remark on the way (see RouteRemark): one step, no tools, nothing stored. */
    protected bool $remark = false;

    public function asRemark(): static
    {
        $this->remark = true;

        return $this;
    }

    /** A remark reads its conversation without belonging to it, so laravel/ai stores nothing of it. */
    public function currentConversation(): ?string
    {
        return $this->remark ? null : $this->conversationId;
    }

    /** The background task this agent runs, when it runs one (see RunAssistantTask). */
    protected ?AssistantTask $task = null;

    /** Runs a background task: its own instructions, tools and step budget. */
    public function forTask(AssistantTask $task): static
    {
        $this->task = $task;

        return $this;
    }

    /** Instructions for the channel this turn arrives through, when it is not the web chat. */
    protected ?string $channelInstructions = null;

    /** The turn continues the person's main thread, which every channel of theirs writes to. */
    protected bool $mainThread = false;

    /**
     * The turn continues the person's main thread (see AssistantChat): $summary sums up its messages
     * up to $summarizedUntil, the ones after it are sent verbatim.
     */
    public function inMainThread(?string $summary = null, ?string $summarizedUntil = null): static
    {
        $this->mainThread = true;
        $this->summary = $summary ?? $this->summary;
        $this->summarizedUntil = $summarizedUntil ?? $this->summarizedUntil;

        return $this;
    }

    /**
     * Keeps the person's message of a turn that failed before its first step, which laravel/ai does not
     * record, so the conversation still shows what went unanswered. Only in a conversation that exists.
     *
     * @param  array<int, mixed>  $attachments
     * @param  string|null  $after  lastMessageId() before the turn
     */
    public function keepUnanswered(string $prompt, array $attachments, ?string $after): void
    {
        $conversation = $this->currentConversation();

        if ($conversation === null || $this->lastMessageId() !== $after) {
            return;
        }

        $participant = $this->conversationParticipant();

        resolve(ConversationStore::class)->storeUserMessage(
            $conversation,
            $participant ? Conversation::participantType($participant) : null,
            $participant ? Conversation::participantKey($participant) : null,
            static::class,
            new UserMessage($prompt, $attachments),
        );
    }

    /** The id of the current conversation's latest message, ordered as stored (uuid7). */
    public function lastMessageId(): ?string
    {
        $conversation = $this->currentConversation();

        return $conversation === null ? null : ConversationMessage::query()->where('conversation_id', $conversation)->max('id');
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [new StopRepeats, new ShowToolImages, new WebSearchAccess];
    }

    /** The turn arrives through Nextcloud Talk, read on a phone. */
    public function viaTalk(): static
    {
        $this->channelInstructions = config('prompts.talk');

        return $this;
    }

    /** @var list<string> */
    protected array $webFetchProviders = [];

    /**
     * The links the assistant's owner gave in this conversation, which its avatars' connectors
     * open like the links their handler writes in-world (see AvatarTool).
     *
     * @var list<string>
     */
    protected array $ownerLinks = [];

    /**
     * Lets this turn fetch web pages on the assistant's always-allowed domains and on the
     * domains of links the person gave in this conversation — written in their own messages and
     * this prompt, or the one link the assistant showed when this prompt is a short yes, never
     * a tool result, a mail or a page. See WebFetchAccess. When the person is the assistant's
     * owner, its avatars may open those links.
     *
     * @param  list<string>  $providers
     */
    public function allowWebFetch(string $prompt, array $providers): static
    {
        $messages = collect($this->messages());
        $ownWords = $messages
            ->filter(fn (Message $message): bool => $message->role === MessageRole::User)
            ->map(fn (Message $message): ?string => $message->content)
            ->push($prompt);
        $lastAnswer = $messages->last(fn (Message $message): bool => $message->role === MessageRole::Assistant)?->content;
        $links = OwnerLinks::from($ownWords, $lastAnswer, $prompt);

        $assistant = $this->chatAssistant ?? Filament::getTenant();
        $user = $this->chatUser ?? auth()->user();
        $this->ownerLinks = $user && $assistant?->isOwnedBy($user) ? $links : [];
        $domains = WebFetchAccess::domains($links);

        // The owner's links also count for their avatar in-world and for background tasks.
        if ($this->ownerLinks !== []) {
            AssistantChat::between($user, $assistant)->keepWebFetchDomains($domains);
        }

        return $this->allowWebFetchOn($domains, $providers);
    }

    /**
     * Lets this turn fetch web pages on these domains and on the assistant's always-allowed ones.
     * See WebFetchAccess.
     *
     * @param  list<string>  $domains
     * @param  list<string>  $providers
     */
    public function allowWebFetchOn(array $domains, array $providers): static
    {
        $assistant = $this->chatAssistant ?? Filament::getTenant();

        $this->webFetchDomains = collect($domains)
            ->merge($assistant?->webFetchDomains() ?? [])
            ->unique()
            ->values()
            ->all();
        $this->webFetchProviders = $providers;

        return $this;
    }

    /**
     * See InstructionsBuilder, the single place both this and the MCP server (which
     * has neither, no auth/tenant there yet) build their instructions from.
     */
    public function instructions(): Stringable|string
    {
        $assistant = $this->chatAssistant ?? Filament::getTenant();
        $user = $this->chatUser ?? auth()->user();

        if ($this->task) {
            return InstructionsBuilder::task($this->task, $assistant, $user);
        }

        $instructions = $this->inWorld
            ? InstructionsBuilder::inWorld($this->inWorld, $assistant, $user, $this->summary)
            : InstructionsBuilder::build($assistant, $user);

        if ($this->mainThread) {
            $instructions .= "\n\n".config('prompts.main_thread');

            if (! $this->inWorld && filled($this->summary)) {
                $instructions .= "\n\n".config('prompts.in_world_summary_intro')."\n{$this->summary}";
            }
        }

        return filled($this->channelInstructions) ? $instructions."\n\n".$this->channelInstructions : $instructions;
    }

    /**
     * The tools available to this user and assistant, then the connector tools of the assistant's
     * avatars (see AvatarTools) and the tools of its external MCP servers, in-world only for a message
     * from the handler (see McpServerTools). laravel/ai's McpServerTool wrapper calls a raw tool directly, so
     * eligibleForRegistration() is checked here: an inactive tool (a mail tool without a mail account,
     * say) must not stay callable from the chat.
     *
     * @return array<int, Tool|AvatarTool|WebFetch|WebSearch>
     */
    public function tools(): iterable
    {
        if ($this->remark) {
            return [];
        }

        $assistant = $this->chatAssistant ?? Filament::getTenant();

        if ($this->inWorld?->fromVisitor()) {
            return $this->visitorTools($assistant);
        }

        $found = $assistant?->option('ai.web_open') ? new FoundLinks($assistant->getKey()) : null;
        $searches = $assistant?->option('ai.web_search') ? (int) config('assistant-mcp-engine.web_search.max_per_turn', 5) : 0;

        $own = collect(
            ToolRegistry::tools()
                ->user($this->chatUser ?? auth()->user())
                ->assistant($assistant)
                ->get()
        )
            ->filter(fn (Tool $tool): bool => $tool->eligibleForRegistration())
            ->values();

        return $own
            ->merge($this->deferred([...AvatarTools::for($assistant, $this->ownerLinks), ...McpServerTools::for($assistant)], $own->all()))
            ->merge($this->taskTools($assistant))
            ->push($this->inWorld || $this->task ? new ShowImage : null)
            ->merge($this->personTools($assistant))
            ->push(WebFetchAccess::tool($this->webFetchDomains, match (true) {
                $this->task !== null => WebFetchAccess::MAX_FETCHES_PER_TASK,
                $found !== null => WebFetchAccess::MAX_FETCHES_PER_OPEN_TURN,
                default => WebFetchAccess::MAX_FETCHES_PER_TURN,
            }, $found))
            // Only the engine's own search tells which addresses it gave.
            ->merge(match (true) {
                $searches <= 0 => [],
                $found !== null => [new SearchWeb($searches, $found)],
                default => [new WebSearch($searches), new SearchWeb($searches)],
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * The avatar and external server tools, as they are when they are few. Past 'tool_search.threshold',
     * the connector's tools for everyone and the 'tool_search.loaded' ones stay loaded and the others wait
     * behind a tool search: the model finds them by name or purpose when it needs them. A provider without
     * tool search gets them all (laravel/ai expands the search).
     *
     * @param  list<McpServerTool>  $tools
     * @param  list<Tool>  $own  The assistant's own tools, always loaded: the search names them too.
     * @return list<McpServerTool|ToolSearch>
     */
    protected function deferred(array $tools, array $own = []): array
    {
        $threshold = (int) config('assistant-mcp-engine.tool_search.threshold', 80);

        if ($threshold <= 0 || count($tools) <= $threshold) {
            return $tools;
        }

        $loaded = [...McpTool::query()->where('always', true)->pluck('name')->all(), ...config('assistant-mcp-engine.tool_search.loaded', [])];
        [$kept, $later] = collect($tools)->partition(fn (McpServerTool $tool): bool => $tool instanceof AvatarTool && in_array($tool->connectorName(), $loaded, true));
        [$kept, $later] = [$kept->values()->all(), $later->values()->all()];

        // A main provider without its own tool search would get every tool: two tools find and run them instead.
        // They know the loaded tools too, so a tool that moved from one side to the other is never lost.
        return $this->providerSearchesTools()
            ? [...$kept, new ToolSearch($later, 'bm25')]
            : [...$kept, new FindTools($later, $kept, $own), new CallTool($later, $kept)];
    }

    /** The turn's main provider has its own tool search (Anthropic, OpenAI); unknown: assume it does. */
    protected function providerSearchesTools(): bool
    {
        $main = $this->webFetchProviders[0] ?? null;

        return $main === null || in_array(config("ai.providers.{$main}.driver"), ['anthropic', 'openai', 'azure'], true);
    }

    /**
     * A visitor's turn: only the avatar tools marked for visitors (see McpTool::forVisitors()), the note about
     * this very visitor and web fetch on the assistant's always-allowed sites. Nothing of the owner's: no memories, mail, files,
     * skills or external servers.
     *
     * @return list<AvatarTool|RememberPerson|ForgetPerson|WebFetch>
     */
    protected function visitorTools(?Assistant $assistant): array
    {
        $allowed = McpTool::forVisitors();

        return collect(AvatarTools::for($assistant))
            ->filter(fn (AvatarTool $tool): bool => in_array($tool->connectorName(), $allowed, true))
            ->merge($this->personTools($assistant))
            ->push(WebFetchAccess::tool($this->webFetchDomains))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * For anyone but the handler, the tools about the sender of an in-world message: keep a line about them, and
     * forget or ignore them when they ask (not for a colleague, who says it as a joke).
     *
     * @return list<\Laravel\Ai\Contracts\Tool>
     */
    protected function personTools(?Assistant $assistant): array
    {
        if (! $assistant || ! $this->inWorld?->aboutPerson()) {
            return [];
        }

        $message = $this->inWorld;

        return array_values(array_filter([
            new RememberPerson($assistant, $message->senderId, $message->senderName),
            AssistantAvatar::isNamed($message->senderName) ? null : new ForgetPerson($message->senderId, $message->senderName, $message->avatar->login_uri),
        ]));
    }

    /**
     * Inside a background task, a tool to wait. Elsewhere, for the owner or the avatars' handler of an
     * assistant with a background task model, the tools to start, follow and cancel its tasks.
     *
     * @return list<\Laravel\Ai\Contracts\Tool>
     */
    protected function taskTools(?Assistant $assistant): array
    {
        if ($this->task) {
            return [new Wait];
        }

        if (! $assistant || ResolveAiModel::task($assistant) === null || $this->inWorld?->fromVisitor()) {
            return [];
        }

        $user = $this->chatUser ?? auth()->user();

        if ($this->inWorld) {
            $message = $this->inWorld;
            $holder = $message->fromHandler && $message->channel === 'im'
                ? AssistantChat::between($assistant->owner, $assistant)
                : $message->avatar->conversations()->firstOrCreate(['key' => $message->key]);
            $start = new StartTask($assistant, $message->avatar,
                ['name' => $message->senderName, 'id' => $message->senderId, 'channel' => $message->channel, 'key' => $message->key,
                    'handler' => $message->fromHandler, 'member' => $message->fromMember,
                    // Their own words, for the language the task and its end speak.
                    'words' => $message->note ? null : Str::limit($message->text, 300)], $holder);
        } else {
            $start = new StartTask($assistant, $assistant->avatars()->where('enabled', true)->orderBy('id')->first(),
                ['name' => $user?->name, 'id' => null, 'channel' => 'chat', 'key' => null], $user ? AssistantChat::between($user, $assistant) : null);
        }

        return [$start, new ListTasks($assistant), new CancelTask($assistant)];
    }

    /**
     * The conversation as laravel/ai sends it, never less, starting with a message of the person.
     * Its start stays put while it grows from HISTORY_MIN to HISTORY_MIN + HISTORY_STEP records,
     * then moves on at once, instead of sliding with every turn: the cached conversation holds.
     * In-world, the stored messages not summarised yet, as they are.
     *
     * @return array<int, Message>
     */
    public function messages(): iterable
    {
        if ($this->inWorld || $this->task) {
            return $this->storedMessages();
        }

        return collect($this->storedMessages())
            ->skipUntil(fn (Message $message): bool => $message->role === MessageRole::User)
            ->values()
            ->all();
    }

    protected function maxConversationMessages(): int
    {
        // A task's own conversation, whole.
        if ($this->task) {
            return max(1, $this->conversationId ? ConversationMessage::query()->where('conversation_id', $this->conversationId)->count() : 0);
        }

        // A summarised conversation: every message after the summary, verbatim.
        if ($this->inWorld || $this->mainThread) {
            return max(1, $this->conversationId ? ConversationMessage::query()
                ->where('conversation_id', $this->conversationId)
                ->when($this->summarizedUntil, fn ($query, string $id) => $query->where('id', '>', $id))
                ->count() : 0);
        }

        $total = $this->conversationId ? ConversationMessage::query()->where('conversation_id', $this->conversationId)->count() : 0;

        return $total <= self::HISTORY_MIN ? max($total, 1) : self::HISTORY_MIN + ($total - self::HISTORY_MIN) % self::HISTORY_STEP;
    }

    /** The most tokens an answer may take, from the assistant's model row (see ResolveAiModel::limits()). */
    protected ?int $outputLimit = null;

    public function limitOutput(?int $tokens): static
    {
        $this->outputLimit = $tokens;

        return $this;
    }

    /** The reasoning effort the assistant's model row asks of its own provider, when that is OpenAI-compatible. */
    protected ?string $effort = null;

    protected ?string $effortProvider = null;

    /**
     * The limits of the assistant's model row (see ResolveAiModel::limits()): its output limit and reasoning effort.
     *
     * @param  array{output?: ?int, effort?: ?string, provider?: ?string}  $limits
     */
    public function withRowLimits(array $limits): static
    {
        $this->effort = $limits['effort'] ?? null;
        $this->effortProvider = $limits['provider'] ?? null;

        return $this->limitOutput($limits['output'] ?? null);
    }

    /** In-world, a bounded number of model steps (see InWorldTurn); elsewhere laravel/ai's default. */
    public function maxSteps(): ?int
    {
        if ($this->remark) {
            return 1;
        }

        if ($this->task) {
            return (int) config('assistant-mcp-engine.tasks.max_steps', 150);
        }

        if ($this->inWorld?->queued) {
            return (int) config('assistant-mcp-engine.in_world.queued.max_steps', 150);
        }

        return $this->inWorld ? (int) config('assistant-mcp-engine.in_world.max_steps', 30) : null;
    }

    /**
     * The assistant's own output limit when its model row sets one (InWorldTurn lowers it where the
     * provider holds credit ahead). Else, in-world, room for a model that thinks before its first word.
     * Elsewhere laravel/ai's default.
     */
    public function maxTokens(): ?int
    {
        return $this->outputLimit ?? ($this->inWorld ? (int) config('assistant-mcp-engine.in_world.max_tokens', 64000) : null);
    }

    /**
     * Extra request fields of the provider, from its 'options' in config('ai.providers'), for example
     * a reasoning effort an OpenAI-compatible endpoint accepts.
     *
     * Anthropic caches tools and instructions (the class attributes) and, with a top-level
     * cache_control, the conversation up to its last message, a breakpoint that moves with it.
     * Other providers cache on their own, or not at all.
     *
     * @return array<string, mixed>
     */
    public function providerOptions(Lab|string $provider): array
    {
        $config = app(AiManager::class)->getInstanceConfig($provider instanceof Lab ? $provider->value : $provider);

        $name = $provider instanceof Lab ? $provider->value : $provider;

        return [
            ...($config['driver'] === Lab::Anthropic->value ? ['cache_control' => ['type' => 'ephemeral', 'ttl' => self::CACHE_TTL]] : []),
            ...($config['options'] ?? []),
            ...($this->effort && AssistantProviderKeys::provider($name) === $this->effortProvider && $config['driver'] === 'openai-compatible' ? ['reasoning_effort' => $this->effort] : []),
        ];
    }

    /**
     * The providers laravel/ai tries, with the assistant's own keys in place of the server's (see
     * AssistantProviderKeys), built here since a queued turn runs in another process.
     *
     * @return array<string, ?string>
     */
    protected function getProvidersAndModels(Lab|array|string|null $provider, ?string $model): array
    {
        return AssistantProviderKeys::apply(
            $this->promptableProvidersAndModels($provider, $model),
            $this->chatAssistant ?? Filament::getTenant(),
        );
    }
}
