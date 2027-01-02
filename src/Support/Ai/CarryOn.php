<?php

namespace Magicoli\AssistantMcpEngine\Support\Ai;

use Closure;
use Laravel\Ai\Responses\Data\FinishReason;
use Laravel\Ai\Responses\TextResponse;

/**
 * A job is never left in the middle, and nobody is left without an answer: an answer that stopped before it was
 * finished (cut at the model's output limit, at the step limit, or back empty without a chosen silence) is
 * carried on in its own conversation, from the steps already done, as long as each round moves the job on.
 */
final class CarryOn
{
    /** Cut at the model's output limit, before any word. */
    public const CUT = 'cut';

    /** Cut at the model's output limit in the middle of its text. */
    public const CUT_TEXT = 'cut_text';

    /** The turn ran all its steps while the job went on. */
    public const STEPS = 'steps';

    /** Back with neither a word, an act nor a chosen silence. */
    public const EMPTY = 'empty';

    /** Why the answer is not finished, or null when it is. */
    public static function unfinished(TextResponse $response, string $answer, ?int $maxSteps): ?string
    {
        $last = $response->steps->last();

        if ($last?->finishReason === FinishReason::Length) {
            return trim($answer) === '' ? self::CUT : self::CUT_TEXT;
        }

        if ($maxSteps !== null && $response->steps->count() >= $maxSteps && $last?->finishReason === FinishReason::ToolCalls) {
            return self::STEPS;
        }

        return trim($answer) === '' && $response->toolCalls->isEmpty() ? self::EMPTY : null;
    }

    /** The round moved the job on: it ran at least one tool. */
    public static function progressed(TextResponse $response): bool
    {
        return $response->toolCalls->isNotEmpty();
    }

    /** What the model is told to carry the job on; $what names the answer it owes ("your answer", "your report"). */
    public static function prompt(string $why, string $answer, ?int $maxSteps, string $what = 'your answer'): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $answer));

        return strtr((string) config("prompts.carry_on.{$why}"), [
            ':what' => $what,
            ':steps' => (string) $maxSteps,
            ':end' => mb_strlen($text) > 200 ? '…'.mb_substr($text, -200) : $text,
        ]);
    }

    /**
     * Carries the response on until its answer is finished, two rounds in a row ran no tool, or 'max_rounds'
     * rounds were asked.
     *
     * @param  Closure(TextResponse): string  $answerOf  the answer a response gives
     * @param  Closure(string): TextResponse  $ask  one more round in the same conversation, with this prompt
     * @param  (Closure(string, TextResponse): void)|null  $carrying  told why, and the response carried on, before each round
     * @return array{0: TextResponse, 1: ?string} the last response, and why it is still unfinished (null: finished)
     */
    public static function run(TextResponse $response, Closure $answerOf, Closure $ask, ?int $maxSteps, ?Closure $carrying = null, string $what = 'your answer'): array
    {
        $idle = self::progressed($response) ? 0 : 1;
        $rounds = 0;

        while (($why = self::unfinished($response, $answer = $answerOf($response), $maxSteps)) !== null) {
            if ($idle >= 2 || $rounds >= (int) config('assistant-mcp-engine.carry_on.max_rounds', 10)) {
                return [$response, $why];
            }

            if ($carrying) {
                $carrying($why, $response);
            }

            $response = $ask(self::prompt($why, $answer, $maxSteps, $what));
            $rounds++;
            $idle = self::progressed($response) ? 0 : $idle + 1;
        }

        return [$response, null];
    }
}
