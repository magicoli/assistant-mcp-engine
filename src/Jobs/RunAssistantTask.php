<?php

namespace Magicoli\AssistantMcpEngine\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Laravel\Ai\Contracts\ConversationStore;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Responses\AgentResponse;
use Magicoli\AssistantMcpEngine\Ai\Agents\PersonalAssistant;
use Magicoli\AssistantMcpEngine\Ai\InWorld\InWorldMessage;
use Magicoli\AssistantMcpEngine\Ai\InWorld\TurnClock;
use Magicoli\AssistantMcpEngine\Ai\Tasks\TaskCancelled;
use Magicoli\AssistantMcpEngine\Ai\Tasks\TaskTooBig;
use Magicoli\AssistantMcpEngine\Ai\Tools\AvatarTool;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatarConversation;
use Magicoli\AssistantMcpEngine\Models\AssistantChat;
use Magicoli\AssistantMcpEngine\Models\AssistantTask;
use Magicoli\AssistantMcpEngine\Support\Ai\ClassifyAiException;
use Magicoli\AssistantMcpEngine\Support\Ai\ModelScope;
use Magicoli\AssistantMcpEngine\Support\Ai\CarryOn;
use Magicoli\AssistantMcpEngine\Support\Ai\ResolveAiModel;
use Magicoli\AssistantMcpEngine\Support\Ai\ToolRecord;
use Throwable;

/**
 * Runs a background task (see StartTask) to its end: the assistant works on the brief with its task model
 * and a large step budget, then its report is stored in the conversation the task came from. A cancelled
 * task stops at its next model or tool call. Runs on config('assistant-mcp-engine.tasks.queue'), whose
 * worker must allow 'timeout' seconds.
 */
class RunAssistantTask implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout;

    /** The task being run in this process, read by the HTTP middleware that stops a cancelled one. */
    private static ?int $running = null;

    public function __construct(public AssistantTask $task)
    {
        $this->timeout = (int) config('assistant-mcp-engine.tasks.timeout', 3600);
        $this->onConnection(config('assistant-mcp-engine.tasks.connection'));
        $this->onQueue(config('assistant-mcp-engine.tasks.queue', 'tasks'));
    }

    public function handle(): void
    {
        $task = $this->task->refresh();

        if ($task->status !== AssistantTask::QUEUED) {
            return;
        }

        $task->update(['status' => AssistantTask::RUNNING, 'started_at' => now()]);
        $assistant = $task->assistant;
        $owner = $assistant->owner;
        $providers = ResolveAiModel::chain($owner, $assistant, ResolveAiModel::task($assistant, $task->kind), ModelScope::InWorld);
        $task->update(['model' => collect($providers)->map(fn (?string $model, string $provider): string => $model ? "{$provider}/{$model}" : $provider)->first()]);
        self::registerCancellation();
        self::$running = $task->getKey();
        app()->instance(AvatarTool::TASK, $task->getKey());

        try {
            $agent = (new PersonalAssistant($owner, $assistant))
                ->forTask($task)
                ->withRowLimits(ResolveAiModel::limits($assistant, ModelScope::InWorld, ResolveAiModel::taskUse($assistant, $task->kind)))
                ->allowWebFetchOn($task->webFetchDomains(), array_keys($providers));
            $agent->forParticipant($task);

            $response = $agent->prompt(
                $task->brief,
                provider: $providers,
                timeout: (int) config('assistant-mcp-engine.tasks.model_timeout', 180),
            );

            // A task never stops in the middle: an unfinished one goes on with its job from the steps already done.
            [$response, $unfinished] = CarryOn::run(
                $response,
                fn (AgentResponse $response): string => InWorldMessage::withoutHeader(ToolRecord::answer($response)),
                fn (string $carry): AgentResponse => $agent->continue($agent->currentConversation(), as: $task)
                    ->prompt($carry, provider: $providers, timeout: (int) config('assistant-mcp-engine.tasks.model_timeout', 180)),
                $agent->maxSteps(),
                what: 'your report',
            );

            $report = match (true) {
                $unfinished === CarryOn::STEPS => 'Stopped before the end, after many rounds of work. What it did stays done; it can be asked to go on.',
                $unfinished !== null => 'Its report was cut off at the model\'s output limit. What it did stays done; ask it what it did.',
                default => InWorldMessage::withoutHeader(ToolRecord::answer($response)) ?: '(no report)',
            };
            $task->update(['conversation_id' => $agent->currentConversation()]);
            $this->finish($task, AssistantTask::DONE, $report);
        } catch (TaskCancelled) {
            $this->finish($task, AssistantTask::CANCELLED, 'Cancelled while it ran.');
        } catch (Throwable $exception) {
            // Too big, even when a tool's request was the one stopped: it ends as failed, with a plain reason.
            for ($cause = $exception; $cause; $cause = $cause->getPrevious()) {
                if ($cause instanceof TaskTooBig) {
                    Log::warning("Task {$task->id} grew too big and was stopped.", ['memory_mb' => (int) (TurnClock::processBytes() / 1048576)]);
                    $this->finish($task, AssistantTask::FAILED, 'Stopped: the job grew too heavy to go on in one go. What it did so far stays done; it can be asked again for the rest.');

                    return;
                }
            }

            report($exception);
            $reason = ClassifyAiException::reason($exception);
            $this->finish($task, AssistantTask::FAILED, 'Stopped: '.($reason ?? class_basename($exception)).'.');
        } finally {
            self::$running = null;
            app()->forgetInstance(AvatarTool::TASK);
        }
    }

    /** Stores the outcome, then a note of it in the conversation the task came from. */
    private function finish(AssistantTask $task, string $status, string $report): void
    {
        $task->refresh();

        if ($task->status === AssistantTask::CANCELLED && $status !== AssistantTask::CANCELLED) {
            $status = AssistantTask::CANCELLED;
        }

        $task->update(['status' => $status, 'report' => $report, 'finished_at' => $task->finished_at ?? now()]);

        // The avatar answers by itself where it was asked; a cancelled task was stopped by someone who knows.
        if ($status !== AssistantTask::CANCELLED && $task->answersByItself()) {
            $this->answerRequester($task);

            return;
        }

        $this->noteInHolder($task);

        if ($status === AssistantTask::FAILED) {
            $this->tellRequester($task);
        }
    }

    /** A turn of the avatar, in the conversation the task was asked from, that tells the result (see RunInWorldTurn). */
    private function answerRequester(AssistantTask $task): void
    {
        $requester = $task->requester;
        $conversation = $task->avatar->conversations()->firstOrCreate(['key' => $requester['key']]);
        $message = new InWorldMessage(
            avatar: $task->avatar,
            key: $requester['key'],
            channel: $requester['channel'],
            senderName: $requester['name'] ?? '',
            senderId: $requester['id'] ?? null,
            text: strtr(config('prompts.task_ended'), [
                ':id' => $task->id, ':kind' => $task->kind ?? 'general', ':requester' => $requester['name'] ?? '',
                ':status' => $task->status, ':report' => $task->report,
                ':language_sentence' => filled($requester['words'] ?? null) ? strtr(config('prompts.task_ended_language'), [':words' => $requester['words']]) : '',
            ]),
            fromHandler: (bool) ($requester['handler'] ?? $task->holder instanceof AssistantChat),
            fromMember: (bool) ($requester['member'] ?? false),
            note: true,
        );

        RunInWorldTurn::accept($message, "task-{$task->id}");
    }

    /** A task that failed cannot say so itself: its avatar tells the person who asked, by IM. */
    private function tellRequester(AssistantTask $task): void
    {
        $id = $task->requester['id'] ?? null;

        if (! $task->avatar || ! $id) {
            return;
        }

        try {
            $task->avatar->mcpClient()->callTool('send_instant_message', [
                'agentId' => $id,
                'message' => __('avatars.tasks.failed', ['brief' => str($task->brief)->limit(80)], $task->assistant->owner?->locale),
            ]);
        } catch (Throwable $exception) {
            Log::warning("Task {$task->id}: the requester was not told it failed.", ['message' => $exception->getMessage()]);
        }
    }

    /**
     * The report, as a connector-like note in the conversation the task came from: the assistant reads it
     * at its next turn there. A conversation that never started has nothing to add it to.
     */
    private function noteInHolder(AssistantTask $task): void
    {
        $holder = $task->holder;
        $conversationId = match (true) {
            $holder instanceof AssistantChat => $holder->mainConversationId(),
            $holder instanceof AssistantAvatarConversation => $holder->conversation_id,
            default => null,
        };

        if (! $holder || ! $conversationId) {
            return;
        }

        try {
            resolve(ConversationStore::class)->storeUserMessage(
                $conversationId,
                Conversation::participantType($holder),
                Conversation::participantKey($holder),
                PersonalAssistant::class,
                new UserMessage(InWorldMessage::NOTE_HEADER."\nTask #{$task->id}".($task->kind ? " ({$task->kind})" : '')." {$task->status}, on {$task->model}. Report:\n{$task->report}"),
            );
        } catch (Throwable $exception) {
            Log::warning("Task {$task->id}: report not added to its conversation.", ['message' => $exception->getMessage()]);
        }
    }

    /**
     * Stops every outgoing HTTP request of a task once it is cancelled, or once its process holds more than
     * 'tasks.memory_mb': its next model step or tool call ends it. Registered once per process; inactive
     * outside a task.
     */
    private static function registerCancellation(): void
    {
        static $factory = null;

        if ($factory === spl_object_id(Http::getFacadeRoot())) {
            return;
        }

        Http::globalRequestMiddleware(function ($request) {
            if (self::$running && AssistantTask::whereKey(self::$running)->where('status', AssistantTask::CANCELLED)->exists()) {
                throw new TaskCancelled('The task was cancelled.');
            }

            if (self::$running && TurnClock::processBytes() > (int) config('assistant-mcp-engine.tasks.memory_mb', 180) * 1048576) {
                throw new TaskTooBig('The task holds too much memory.');
            }

            return $request;
        });

        $factory = spl_object_id(Http::getFacadeRoot());
    }
}
