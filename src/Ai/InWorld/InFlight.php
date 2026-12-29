<?php

namespace Magicoli\AssistantMcpEngine\Ai\InWorld;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Laravel\Ai\Events\ToolInvoked;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatarConversation;

/**
 * The record of the turn an in-world conversation is running: its message, then each tool it called, written
 * as it goes. A turn that ends clears it; a turn cut short (a restart, a killed process) leaves it, and the
 * conversation's next turn starts from it (see note()).
 */
class InFlight
{
    /** The tools listed in the note, the latest ones. */
    public const MAX_TOOLS = 20;

    private static ?int $listening = null;

    public function __construct(private AssistantAvatarConversation $conversation) {}

    /**
     * Starts the record of a turn and keeps each tool call of this process in it, until stop(). A $queued turn
     * runs on a worker, which a deploy lets finish: the deploy does not wait for it (see RunningTurnsCommand).
     */
    public static function start(AssistantAvatarConversation $conversation, string $prompt, bool $queued = false): self
    {
        $conversation->update(['in_flight' => ['prompt' => $prompt, 'started_at' => now()->toIso8601String(), 'queued' => $queued, 'tools' => []]]);
        $record = new self($conversation);
        app()->instance(self::class, $record);
        self::listen();

        return $record;
    }

    /** The turn ended, answered or failed in a way it handled: nothing to pick up. */
    public function stop(): void
    {
        $this->conversation->update(['in_flight' => null]);
        app()->forgetInstance(self::class);
    }

    public function tool(string $name, array $arguments, mixed $result): void
    {
        $record = $this->conversation->in_flight ?? [];
        $record['tools'][] = [
            'name' => $name,
            'arguments' => Str::limit(json_encode($arguments, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '', 300),
            'result' => Str::limit(is_string($result) ? $result : (json_encode($result, JSON_UNESCAPED_UNICODE) ?: ''), 300),
        ];
        $this->conversation->update(['in_flight' => $record]);
    }

    /**
     * What a turn cut short left, as a note for the next one, then cleared; null when the last turn ended.
     */
    public static function note(AssistantAvatarConversation $conversation): ?string
    {
        $record = $conversation->in_flight;

        if (! $record) {
            return null;
        }

        $conversation->update(['in_flight' => null]);
        $tools = collect($record['tools'] ?? [])->take(-self::MAX_TOOLS)
            ->map(fn (array $tool): string => "- {$tool['name']}({$tool['arguments']}) → {$tool['result']}")
            ->implode("\n");

        return InWorldMessage::NOTE_HEADER."\n".strtr((string) config('prompts.in_world_cut'), [
            ':prompt' => $record['prompt'] ?? '',
            ':tools' => $tools !== '' ? $tools : (string) config('prompts.in_world_cut_no_tool'),
        ]);
    }

    /** Registered once per application: inactive outside a recorded turn. */
    private static function listen(): void
    {
        $dispatcher = spl_object_id(Event::getFacadeRoot());

        if (self::$listening === $dispatcher) {
            return;
        }

        Event::listen(ToolInvoked::class, function (ToolInvoked $event): void {
            if (app()->bound(self::class)) {
                $name = method_exists($event->tool, 'name') ? $event->tool->name() : class_basename($event->tool);
                app(self::class)->tool($name, $event->arguments, $event->result);
            }
        });

        self::$listening = $dispatcher;
    }
}
