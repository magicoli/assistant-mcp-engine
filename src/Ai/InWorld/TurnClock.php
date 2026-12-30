<?php

namespace Magicoli\AssistantMcpEngine\Ai\InWorld;

/**
 * The time budget of one in-world turn, counted from the request's start (see config
 * 'assistant-mcp-engine.in_world'). Bound in the container for the turn only.
 */
final class TurnClock
{
    public function __construct(private readonly float $startedAt, private readonly bool $queued = false) {}

    public static function start(): self
    {
        return new self((float) (defined('LARAVEL_START') ? LARAVEL_START : microtime(true)));
    }

    /** A queued turn: no limit on the turn, only each request's own and the emergency stop ('in_world.queued.timeout'). */
    public static function queued(): self
    {
        return new self(microtime(true), true);
    }

    public function elapsed(): float
    {
        return microtime(true) - $this->startedAt;
    }

    /** No more avatar tool call: the model must answer now. */
    public function toolsClosed(): bool
    {
        return ! $this->queued && $this->elapsed() >= config('assistant-mcp-engine.in_world.tools_until', 80);
    }

    /** No more model step: the turn ends without the model. */
    public function outOfTime(): bool
    {
        return ! $this->queued && $this->elapsed() >= config('assistant-mcp-engine.in_world.answer_by', 145);
    }

    /** A queued turn's process holds more than 'in_world.queued.memory_mb': it stops before its next request. */
    public function tooBig(): bool
    {
        return $this->queued && self::processBytes() > (int) config('assistant-mcp-engine.in_world.queued.memory_mb', 180) * 1048576;
    }

    /**
     * The memory the process holds (VmRSS): more than PHP's own count, which leaves out what the HTTP and TLS
     * libraries allocate, and what the system has not taken back. PHP's count where /proc is not there.
     */
    public static function processBytes(): int
    {
        $status = @file_get_contents('/proc/self/status');

        return $status !== false && preg_match('/^VmRSS:\s+(\d+)\s+kB/m', $status, $match)
            ? (int) $match[1] * 1024
            : memory_get_usage(true);
    }

    /** Seconds left before every request of the turn must have ended. */
    public function secondsUntilFinish(): float
    {
        return ($this->queued ? config('assistant-mcp-engine.in_world.queued.timeout', 3600) : config('assistant-mcp-engine.in_world.finish_by', 170)) - $this->elapsed();
    }

    /** Seconds left before tool calls close, for waiting on a busy conversation. */
    public function secondsUntilToolsClose(): int
    {
        return max(0, (int) floor(config('assistant-mcp-engine.in_world.tools_until', 80) - $this->elapsed()));
    }
}
