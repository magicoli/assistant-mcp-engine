<?php

namespace Magicoli\AssistantMcpEngine\Ai\InWorld;

use Closure;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Events\StepCompleted;
use Laravel\Ai\Responses\Data\Step;

/**
 * Sends at once the text the agent writes before each of its tool calls: the person hears from the
 * avatar before a long task and along the way, as it happens. Bound in the container for the turn only.
 */
final class FirstLine
{
    /** Connector tools that send text in-world: a line they already sent is not sent again. */
    public const SENDING_TOOLS = ['chat', 'chat_whisper', 'chat_shout', 'send_instant_message', 'group_chat_send'];

    /** @var list<int> the steps whose text went out */
    private array $sent = [];

    /** @var list<string> */
    private array $lines = [];

    private int $step = -1;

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
        if ($event->agent !== $this->agent) {
            return;
        }

        $this->step++;

        if ($event->response->toolCalls === []) {
            return;
        }

        $line = trim(str_replace(['%not_for_me%', '%quit%'], '', InWorldMessage::withoutHeader($event->response->text)));

        if ($line === '' || in_array(self::normalize($line), $this->lines, true)) {
            return;
        }

        $this->sent[] = $this->step;
        $this->lines[] = self::normalize($line);

        if (! self::saidBy($event->response->toolCalls, $line)) {
            ($this->send)($line);
        }
    }

    /**
     * The steps whose text the person already got, so the reply does not say it again.
     *
     * @return list<int>
     */
    public function sentSteps(): array
    {
        return $this->sent;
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
