<?php

namespace Magicoli\AssistantMcpEngine\Ai\InWorld;

/**
 * The time budget of one in-world turn, counted from the request's start (see config
 * 'assistant-mcp-engine.in_world'). Bound in the container for the turn only.
 */
final class TurnClock
{
    public function __construct(private readonly float $startedAt) {}

    public static function start(): self
    {
        return new self((float) (defined('LARAVEL_START') ? LARAVEL_START : microtime(true)));
    }

    public function elapsed(): float
    {
        return microtime(true) - $this->startedAt;
    }

    /** No more avatar tool call: the model must answer now. */
    public function toolsClosed(): bool
    {
        return $this->elapsed() >= config('assistant-mcp-engine.in_world.tools_until', 80);
    }

    /** No more model step: the turn ends without the model. */
    public function outOfTime(): bool
    {
        return $this->elapsed() >= config('assistant-mcp-engine.in_world.answer_by', 145);
    }

    /** Seconds left before every request of the turn must have ended. */
    public function secondsUntilFinish(): float
    {
        return config('assistant-mcp-engine.in_world.finish_by', 170) - $this->elapsed();
    }

    /** Seconds left before tool calls close, for waiting on a busy conversation. */
    public function secondsUntilToolsClose(): int
    {
        return max(0, (int) floor(config('assistant-mcp-engine.in_world.tools_until', 80) - $this->elapsed()));
    }
}
