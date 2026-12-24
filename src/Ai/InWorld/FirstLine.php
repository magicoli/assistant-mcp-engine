<?php

namespace Magicoli\AssistantMcpEngine\Ai\InWorld;

use Closure;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Events\StepCompleted;
use Laravel\Ai\Responses\Data\Step;

/**
 * Sends, once per in-world turn, the text the agent wrote before its tools: the person hears from the
 * avatar before a long task. Bound in the container for the turn only.
 */
final class FirstLine
{
    /** Connector tools that send text in-world: a line they already sent is not sent again. */
    public const SENDING_TOOLS = ['chat', 'chat_whisper', 'chat_shout', 'send_instant_message', 'group_chat_send'];

    private bool $sent = false;

    /**
     * @param  Closure(string): void  $send
     */
    public function __construct(private readonly Agent $agent, private readonly Closure $send) {}

    /** Listens to every step of the application: only a step of this turn's agent that calls tools counts. */
    public static function listen(StepCompleted $event): void
    {
        if (app()->bound(self::class)) {
            app(self::class)->handle($event);
        }
    }

    public function handle(StepCompleted $event): void
    {
        if ($this->sent || $event->agent !== $this->agent || $event->response->toolCalls === []) {
            return;
        }

        $line = trim(str_replace(['%not_for_me%', '%quit%'], '', InWorldMessage::withoutHeader($event->response->text)));

        if ($line === '') {
            return;
        }

        $this->sent = true;

        if (! self::saidBy($event->response->toolCalls, $line)) {
            ($this->send)($line);
        }
    }

    /**
     * The step whose line the person got at once: the first that calls tools after saying something.
     *
     * @param  iterable<int, Step>  $steps
     */
    public static function sentStep(iterable $steps): ?int
    {
        foreach ($steps as $index => $step) {
            if ($step->toolCalls !== [] && trim(str_replace(['%not_for_me%', '%quit%'], '', InWorldMessage::withoutHeader($step->text))) !== '') {
                return $index;
            }
        }

        return null;
    }

    /**
     * Whether one of these tool calls sends these words in-world.
     *
     * @param  iterable<int, object>  $toolCalls
     */
    public static function saidBy(iterable $toolCalls, string $text): bool
    {
        $text = self::normalize($text);

        return collect($toolCalls)->contains(function (object $call) use ($text): bool {
            $name = preg_replace('/^avatar\d+_/', '', (string) $call->name);

            return in_array($name, self::SENDING_TOOLS, true)
                && collect($call->arguments)->contains(fn (mixed $value): bool => is_string($value) && self::normalize($value) === $text);
        });
    }

    private static function normalize(string $text): string
    {
        return Str::lower(trim(preg_replace('/\s+/u', ' ', str_replace(['%not_for_me%', '%quit%'], '', $text))));
    }
}
