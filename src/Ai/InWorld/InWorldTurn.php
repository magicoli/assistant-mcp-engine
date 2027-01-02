<?php

namespace Magicoli\AssistantMcpEngine\Ai\InWorld;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\ConversationStore;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\MessageRole;
use Laravel\Ai\Models\ConversationMessage;
use Laravel\Ai\Responses\AgentResponse;
use Magicoli\AssistantMcpEngine\Ai\Agents\PersonalAssistant;
use Magicoli\AssistantMcpEngine\Ai\Tools\ForgetPerson;
use Magicoli\AssistantMcpEngine\Jobs\CompactConversation;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatarConversation;
use Magicoli\AssistantMcpEngine\Models\AssistantIgnoredPerson;
use Magicoli\AssistantMcpEngine\Models\AssistantInWorldTurn;
use Magicoli\AssistantMcpEngine\Models\AssistantChat;
use Magicoli\AssistantMcpEngine\Support\Ai\ClassifyAiException;
use Magicoli\AssistantMcpEngine\Support\Ai\ConversationCompactor;
use Magicoli\AssistantMcpEngine\Support\Ai\ModelScope;
use Magicoli\AssistantMcpEngine\Support\Ai\ProviderFailures;
use Magicoli\AssistantMcpEngine\Support\Ai\ProviderOutage;
use Magicoli\AssistantMcpEngine\Support\Ai\CarryOn;
use Magicoli\AssistantMcpEngine\Support\Ai\ResolveAiModel;
use Magicoli\AssistantMcpEngine\Support\Ai\ToolRecord;
use Magicoli\AssistantMcpEngine\Support\OwnerLinks;
use Magicoli\AssistantMcpEngine\Support\WebFetchAccess;
use Throwable;

/**
 * Answers one in-world message: within the request, in bounded time (see TurnClock), or on the queue with
 * no limit on the turn (handleQueued(), see RunInWorldTurn). The agent runs on the stored conversation of
 * the message's key, one turn at a time per conversation.
 */
class InWorldTurn
{
    /** The HTTP factory the cutoff is registered on: a new application has a new factory. */
    /** @var \WeakMap<object, true>|null HTTP factories the cutoff is registered on. */
    private static ?\WeakMap $cutoffFactories = null;

    /**
     * @return array{reply: string, status: string, conversation_id: ?string, elapsed_ms: int}
     */
    public function handle(InWorldMessage $message): array
    {
        if ($message->routeProgress()) {
            return app(RouteRemark::class)->handle($message);
        }

        $clock = TurnClock::start();
        app()->instance(TurnClock::class, $clock);
        ProviderOutage::noteHandler($message);
        self::registerHttpCutoff();

        try {
            $conversation = $message->avatar->conversations()->firstOrCreate(['key' => $message->key]);
            $this->noteHandlerLinks($conversation, $message);
            $lock = Cache::lock("assistant-avatar-conversation:{$conversation->getKey()}", $this->lockSeconds());

            if (! $this->acquire($lock, $clock, $message->retry)) {
                // A message sent again while its first turn still runs: that turn answers it.
                if (! $message->retry) {
                    $this->hold($conversation, $message);
                }

                return $this->result('', 'busy', $conversation, $clock);
            }

            try {
                // A message sent again after its stream was cut: the answer its first turn gave, if it gave one.
                $answered = $message->retry ? Cache::get($this->answerKey($conversation, $message)) : null;

                if ($answered) {
                    Log::info('An in-world message sent again was already answered; that answer is returned.', ['conversation' => $conversation->getKey()]);

                    return $this->result($answered['reply'], $answered['status'], $conversation, $clock);
                }

                return $this->run($conversation->refresh(), $message, $clock);
            } finally {
                $lock->release();
            }
        } finally {
            app()->forgetInstance(TurnClock::class);
        }
    }

    /**
     * A queued turn (see RunInWorldTurn): the caller holds the conversation and the turn has no limit of its own.
     *
     * @param  list<string>  $held  messages that came while the conversation was busy, answered with this one
     * @param  ?AssistantInWorldTurn  $answering  the queued turn that answers, which can say a line before its reply
     * @return array{reply: string, status: string, conversation_id: ?string, elapsed_ms: int}
     */
    public function handleQueued(AssistantAvatarConversation $conversation, InWorldMessage $message, array $held, ?AssistantInWorldTurn $answering = null): array
    {
        $clock = TurnClock::queued();
        app()->instance(TurnClock::class, $clock);
        ProviderOutage::noteHandler($message);
        self::registerHttpCutoff();

        try {
            $this->noteHandlerLinks($conversation, $message);

            return $this->run($conversation->refresh(), $message, $clock, $held, $answering);
        } finally {
            app()->forgetInstance(TurnClock::class);
        }
    }

    /**
     * @param  list<string>  $alsoHeld  messages held by the queue, after the conversation's own held ones
     * @return array{reply: string, status: string, conversation_id: ?string, elapsed_ms: int}
     */
    private function run(AssistantAvatarConversation $conversation, InWorldMessage $message, TurnClock $clock, array $alsoHeld = [], ?AssistantInWorldTurn $answering = null): array
    {
        $ignored = $this->ignored($message, $conversation, $clock);

        if ($ignored) {
            return $ignored;
        }

        $avatar = $message->avatar;
        $assistant = $avatar->assistant;
        $owner = $assistant->owner;
        // The owner's language for the owner; a visitor's is not known.
        $locale = $message->fromHandler ? $owner?->locale : null;
        $scope = $message->fromVisitor() ? ModelScope::Visitor : ModelScope::InWorld;
        $providers = ResolveAiModel::chain($owner, $assistant, scope: $scope);

        // The handler's IMs continue the owner's main thread; anyone else's, and local chat, their own conversation.
        $thread = $message->fromHandler && $message->channel === 'im' ? AssistantChat::between($owner, $assistant) : null;
        $holder = $thread ?? $conversation;
        $participant = $thread ?? $avatar;
        $conversationId = $thread ? $thread->mainConversationId() : $conversation->conversation_id;

        $held = [...($conversation->pending ?? []), ...$alsoHeld];
        $conversation->update(['pending' => null]);

        $limits = ResolveAiModel::limits($assistant, $scope);

        // A title per in-world conversation is never shown, and would cost one more model call.
        config(['ai.conversations.generate_title' => false]);

        $ownerDomains = $message->fromHandler && $owner ? AssistantChat::between($owner, $assistant)->web_fetch_domains ?? [] : [];

        $agent = (new PersonalAssistant($owner, $assistant, $message, $holder->summary, $holder->summarized_until))
            ->withRowLimits([...$limits, 'output' => $limits['output'] ?? self::paidAheadLimit($providers)])
            ->allowWebFetchOn([...($conversation->web_fetch_domains ?? []), ...$ownerDomains], array_keys($providers));

        if ($thread) {
            $agent->inMainThread();
        }

        $conversationId
            ? $agent->continue($conversationId, as: $participant)
            : $agent->forParticipant($participant);

        $prompt = $this->promptText($held, $message);
        $prompt = $message->routeEnd() ? RouteRemark::finish($conversation, $message).$prompt : $prompt;
        $cut = InFlight::note($conversation);
        $prompt = $cut ? $cut."\n\n".config('prompts.in_world_now')."\n\n".$prompt : $prompt;
        $inFlight = InFlight::start($conversation, $prompt, $message->queued);
        $startedAt = now()->startOfSecond();

        $failures = app(ProviderFailures::class);
        $mark = $failures->mark();

        try {
            $timeout = (int) ($message->queued
                ? config('assistant-mcp-engine.in_world.queued.step_timeout', 120)
                : config('assistant-mcp-engine.in_world.model_timeout', 60));
            $response = $agent->prompt($prompt, provider: $providers, timeout: $timeout);

            // A job never stops in the middle: an unfinished answer is carried on from the steps already done.
            $told = false;
            [$response, $unfinished] = CarryOn::run(
                $response,
                fn (AgentResponse $response): string => InWorldMessage::withoutHeader(ToolRecord::answer($response)),
                function (string $carry) use ($agent, $participant, $providers, $timeout): AgentResponse {
                    if ($conversationId = $agent->currentConversation()) {
                        $agent->continue($conversationId, as: $participant);
                    }

                    return $agent->prompt($carry, provider: $providers, timeout: $timeout);
                },
                $agent->maxSteps(),
                function (string $why, AgentResponse $response) use ($answering, $locale, &$told): void {
                    // A long job: the person hears once that it goes on (a queued turn can say a line before its reply).
                    if ($answering && ! $told && ($why === CarryOn::STEPS || CarryOn::progressed($response))) {
                        TurnOutput::add($answering, ['type' => 'text', 'text' => __('avatars.in_world.still_working', locale: $locale)]);
                        $told = true;
                    }
                },
            );
            $inFlight->stop();
        } catch (OutOfTime) {
            $inFlight->stop();
            $this->keep($conversation, $thread, $participant, $message, $held, $prompt, $startedAt);

            return $this->result(__('avatars.in_world.out_of_time', locale: $locale), 'timeout', $conversation, $clock);
        } catch (Throwable $exception) {
            // Too big, even when a tool's request was the one stopped: the record stays, and the next turn of
            // the conversation goes on from where this one stopped.
            if (self::causedBy($exception, TurnTooBig::class)) {
                app()->forgetInstance(InFlight::class);
                $this->keep($conversation, $thread, $participant, $message, $held, $prompt, $startedAt);
                Log::warning('A queued in-world turn grew too big and was stopped.', ['conversation' => $conversation->getKey(), 'memory_mb' => (int) (TurnClock::processBytes() / 1048576)]);

                // Only the handler hears why; anyone else a neutral line.
                return $this->result(__($message->fromHandler ? 'avatars.in_world.too_big' : 'avatars.in_world.too_big_visitor', locale: $locale), 'failed', $conversation, $clock);
            }

            $inFlight->stop();

            // The provider's own words, for the connector's logs only: the reply is the excuse the person reads.
            return [...$this->failure($exception, $message, $conversation, $thread, $participant, $held, $prompt, $startedAt, $failures, $mark, $owner, $locale, $clock),
                'error' => Str::limit(ProviderFailures::answer($exception), 500)];
        }

        $conversation->update(['conversation_id' => $agent->currentConversation()]);
        $thread?->adopt($agent->currentConversation());
        ProviderOutage::ended($avatar, $owner?->locale);
        $this->compactLater($holder, $agent->currentConversation(), ResolveAiModel::summary($providers, $owner, $assistant, $scope), $assistant, $limits['input']);

        $reply = InWorldMessage::withoutHeader(ToolRecord::answer($response));

        // Still unfinished after carrying it on: one plain line, never a silence nor a half answer.
        if ($unfinished !== null) {
            Log::warning('An in-world answer stayed unfinished.', ['conversation' => $conversation->getKey(), 'why' => $unfinished]);
            $line = $unfinished === CarryOn::STEPS ? 'too_long' : 'answer_cut';

            return $this->result(__("avatars.in_world.{$line}".($message->fromHandler ? '' : '_visitor'), locale: $locale), 'failed', $conversation, $clock);
        }

        $reply = $this->alreadySent($response, $reply) ? '' : $reply;
        $reply = self::forgotten($response) ?? $reply;
        $status = $clock->toolsClosed() ? 'late' : 'ok';
        Cache::put($this->answerKey($conversation, $message), ['reply' => $reply, 'status' => $status], now()->addMinutes(5));

        // A turn that handed a job to a background task: its reply announces it, which the connector marks.
        return [...$this->result($reply, $status, $conversation, $clock), ...(self::startedTask($response) ? ['subtask' => true] : [])];
    }

    /**
     * Someone who asked not to be listened to, on a connector that does not know it yet: silence, or the
     * system's answer to a private message. No model reads it.
     *
     * @return array{reply: string, status: string, conversation_id: ?string, elapsed_ms: int}|null
     */
    private function ignored(InWorldMessage $message, AssistantAvatarConversation $conversation, TurnClock $clock): ?array
    {
        if ($message->fromHandler || $message->note || ! AssistantIgnoredPerson::ignores($message->senderId, $message->avatar->assistant->owner_id)) {
            return null;
        }

        $said = $message->channel === 'im' ? AssistantIgnoredPerson::privateMessage($message->senderId, $message->avatar->assistant->owner_id) : '';

        return $said === null ? null : $this->result($said === '' ? '%not_for_me%' : $said, 'ok', $conversation, $clock);
    }

    /** The answer to someone the turn forgot, word for word (see ForgetPerson). */
    private static function forgotten(AgentResponse $response): ?string
    {
        return collect($response->steps)->flatMap(fn ($step): array => $step->toolResults)
            ->filter(fn ($result): bool => $result->name === 'forget_person')
            ->map(fn ($result): ?string => ForgetPerson::sent((string) $result->result))
            ->filter()->last();
    }

    /** One of the turn's tool calls started a background task (see StartTask). */
    private static function startedTask(AgentResponse $response): bool
    {
        return collect($response->steps)->flatMap(fn ($step): array => $step->toolResults)
            ->contains(fn ($result): bool => $result->name === 'start_task' && str_starts_with((string) $result->result, 'Task #'));
    }

    /** Where a turn's answer is kept a few minutes, for the same message sent again (see the connector's retry). */
    private function answerKey(AssistantAvatarConversation $conversation, InWorldMessage $message): string
    {
        return "assistant-avatar-answer:{$conversation->getKey()}:".sha1($message->prompt());
    }

    /**
     * Summarises the conversation on the queue once it passed its threshold, so the next turn starts
     * from the summary and this one never waits for it.
     *
     * @param  array<string, ?string>  $providers
     */
    private function compactLater(Model $holder, ?string $conversationId, array $providers, Assistant $assistant, ?int $inputLimit): void
    {
        $holder->refresh();

        if ($conversationId && ConversationCompactor::due($holder, $conversationId, $inputLimit)) {
            CompactConversation::dispatch($holder, $conversationId, $providers, $assistant, $inputLimit);
        }
    }

    private function lockSeconds(): int
    {
        return (int) config('assistant-mcp-engine.in_world.finish_by', 170) + 10;
    }

    /** Waits for the conversation's running turn, at most half the time left for tools (all of it for a retry). */
    private function acquire(Lock $lock, TurnClock $clock, bool $retry = false): bool
    {
        $wait = $retry ? $clock->secondsUntilToolsClose() : intdiv($clock->secondsUntilToolsClose(), 2);

        if ($wait < 1) {
            return (bool) $lock->get();
        }

        try {
            return (bool) $lock->block($wait);
        } catch (LockTimeoutException) {
            return false;
        }
    }

    /**
     * After a failed turn: a turn that made steps is stored with its message, as failed, and the
     * conversation goes on from it; otherwise the message is held for the next turn.
     *
     * @param  array<int, string>  $held  messages held before this one
     */
    private function keep(AssistantAvatarConversation $conversation, ?AssistantChat $thread, Model $participant, InWorldMessage $message, array $held, string $prompt, CarbonInterface $startedAt): void
    {
        $stored = ConversationMessage::query()
            ->where('role', 'user')
            ->where('content', $prompt)
            ->where('participant_type', $participant->getMorphClass())
            ->where('participant_id', $participant->getKey())
            ->where('created_at', '>=', $startedAt)
            ->latest('id')
            ->first();

        if ($stored) {
            $conversation->update(['conversation_id' => $stored->conversation_id]);
            $thread?->adopt($stored->conversation_id);

            return;
        }

        $this->hold($conversation, $message, $held);
    }

    /**
     * Keeps the domains of the links the handler wrote, and of the one link the assistant showed when they
     * answer a short yes: for this turn and the next ones, on every channel.
     */
    private function noteHandlerLinks(AssistantAvatarConversation $conversation, InWorldMessage $message): void
    {
        if (! $message->fromHandler) {
            return;
        }

        $owner = $message->avatar->assistant->owner;
        $chat = $owner ? AssistantChat::between($owner, $message->avatar->assistant) : null;
        $thread = $chat && $message->channel === 'im' ? $chat->mainConversationId() : $conversation->conversation_id;
        $shown = $thread && OwnerLinks::isYes($message->text)
            ? app(ConversationStore::class)->getLatestConversationMessages($thread, 1)
                ->last(fn (Message $said): bool => $said->role === MessageRole::Assistant)?->content
            : null;
        $domains = WebFetchAccess::domains(OwnerLinks::from([$message->text], $shown, $message->text));

        $conversation->keepWebFetchDomains($domains);
        $chat?->keepWebFetchDomains($domains);
    }

    /**
     * Keeps a message for the conversation's next turn, so it is never lost.
     *
     * @param  array<int, string>  $earlier  messages held before this one
     */
    private function hold(AssistantAvatarConversation $conversation, InWorldMessage $message, array $earlier = []): void
    {
        DB::transaction(function () use ($conversation, $message, $earlier): void {
            $row = AssistantAvatarConversation::query()->lockForUpdate()->find($conversation->getKey());
            $row->update(['pending' => [...$earlier, ...($row->pending ?? []), $message->prompt()]]);
        });
    }

    /**
     * @param  array<int, string>  $held
     */
    private function promptText(array $held, InWorldMessage $message): string
    {
        if ($held === []) {
            return $message->prompt();
        }

        return config('prompts.in_world_held')."\n\n".implode("\n\n", $held)."\n\n".config('prompts.in_world_now')."\n\n".$message->prompt();
    }

    /** @param  class-string<Throwable>  $class */
    private static function causedBy(Throwable $exception, string $class): bool
    {
        for ($cause = $exception; $cause; $cause = $cause->getPrevious()) {
            if ($cause instanceof $class) {
                return true;
            }
        }

        return false;
    }

    /**
     * Without an output limit of its row, a turn whose main provider holds credit ahead for the longest answer it
     * may give (OpenRouter) is bounded lower than the in-world default, which fits a model that thinks first.
     *
     * @param  array<string, ?string>  $providers
     */
    private static function paidAheadLimit(array $providers): ?int
    {
        $driver = config('ai.providers.'.array_key_first($providers).'.driver');

        return in_array($driver, (array) config('assistant-mcp-engine.in_world.paid_ahead_drivers', ['openrouter']), true)
            ? (int) config('assistant-mcp-engine.in_world.paid_ahead_max_tokens', 4096)
            : null;
    }

    /** The reply was already sent in-world, word for word, by one of the turn's own tool calls. */
    private function alreadySent(AgentResponse $response, string $reply): bool
    {
        return trim(str_replace(['%not_for_me%', '%quit%'], '', $reply)) !== '' && FirstLine::saidBy($response->toolCalls, $reply);
    }

    /**
     * After a turn the model provider refused: the turn is kept for the next one, and the reply is the excuse
     * for the main provider's reason (or both, for the handler, when the fallback failed for another).
     *
     * @param  array<int, string>  $held
     * @return array{reply: string, status: string, conversation_id: ?string, elapsed_ms: int}
     */
    private function failure(Throwable $exception, InWorldMessage $message, AssistantAvatarConversation $conversation, ?AssistantChat $thread, Model $participant, array $held, string $prompt, CarbonInterface $startedAt, ProviderFailures $failures, int $mark, ?Model $owner, ?string $locale, TurnClock $clock): array
    {
        report($exception);
        Log::error('The model provider refused an in-world turn.', ['answer' => ProviderFailures::answer($exception)]);
        $this->keep($conversation, $thread, $participant, $message, $held, $prompt, $startedAt);

        // The main provider's reason is the one to act on, not its fallback's.
        $main = $failures->firstSince($mark) ?? $exception;
        $outage = ProviderOutage::kind($main);

        if ($outage) {
            ProviderOutage::started($message, $outage, $main, $owner?->locale);
        }

        // The handler hears both reasons when the fallback failed for another one than the main provider.
        if ($message->fromHandler && $main !== $exception && ProviderFailures::cause($main) !== ProviderFailures::cause($exception)) {
            return $this->result(__('avatars.in_world.failed_both', [
                'provider' => Str::headline((string) $failures->firstProviderSince($mark)),
                'first' => __('avatars.in_world.causes.'.ProviderFailures::cause($main), locale: $locale),
                'second' => __('avatars.in_world.causes.'.ProviderFailures::cause($exception), locale: $locale),
            ], $locale), 'failed', $conversation, $clock);
        }

        if ($outage) {
            return $this->result(ProviderOutage::reply($message, $outage, $owner?->locale), 'failed', $conversation, $clock);
        }

        $reason = $message->fromHandler ? ClassifyAiException::reason($main) : null;

        return $this->result(__($reason ? "avatars.in_world.failed_{$reason}" : 'avatars.in_world.failed', locale: $locale), 'failed', $conversation, $clock);
    }

    /**
     * Cuts every outgoing HTTP request once an in-world turn is out of time, so no model step starts
     * after 'answer_by', or once a queued turn holds too much memory. Registered once per application;
     * inactive outside a turn.
     */
    private static function registerHttpCutoff(): void
    {
        $factory = Http::getFacadeRoot();
        self::$cutoffFactories ??= new \WeakMap;

        if (isset(self::$cutoffFactories[$factory])) {
            return;
        }

        Http::globalMiddleware(TurnHttp::middleware());
        Http::globalRequestMiddleware(function ($request) {
            if (app()->bound(TurnClock::class) && app(TurnClock::class)->outOfTime()) {
                throw new OutOfTime('The in-world turn is out of time.');
            }

            if (app()->bound(TurnClock::class) && app(TurnClock::class)->tooBig()) {
                throw new TurnTooBig('The in-world turn holds too much memory.');
            }

            return $request;
        });

        self::$cutoffFactories[$factory] = true;
    }

    /**
     * @return array{reply: string, status: string, conversation_id: ?string, elapsed_ms: int}
     */
    private function result(string $reply, string $status, AssistantAvatarConversation $conversation, TurnClock $clock): array
    {
        return [
            'reply' => $reply,
            'status' => $status,
            'conversation_id' => $conversation->conversation_id,
            'elapsed_ms' => (int) round($clock->elapsed() * 1000),
        ];
    }
}
