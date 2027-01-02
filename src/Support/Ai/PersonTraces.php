<?php

namespace Magicoli\AssistantMcpEngine\Support\Ai;

use Illuminate\Support\Str;

/**
 * Finds and removes what someone said, and their name, in the stored text of a shared in-world conversation
 * (see InWorldMessage::prompt() for its form).
 */
final class PersonTraces
{
    private const SOMEONE = 'someone';

    /** @var list<string> the ways their name is written, the longest first */
    private array $names;

    public function __construct(private string $personId, string $name)
    {
        // A hypergrid visitor is "First.Last @grid:port", and often called "First Last".
        $plain = trim(Str::before($name, '@'));
        $this->names = collect([$name, $plain, str_replace('.', ' ', $plain)])
            ->map(fn (string $form): string => trim($form))
            ->filter(fn (string $form): bool => mb_strlen($form) >= 3)
            ->unique()->sortByDesc(fn (string $form): int => mb_strlen($form))->values()->all();
    }

    /** The text, JSON or not, holds their name or their avatar id. */
    public function in(string $text): bool
    {
        return stripos($text, $this->personId) !== false || $this->unnamed($text) !== $text;
    }

    /** The text with their name replaced and their avatar id gone; JSON stays valid. */
    public function unnamed(string $text): string
    {
        $text = str_ireplace($this->personId, '', $text);

        // Inside JSON, a name may come right after an escaped quote (\u0022).
        foreach ($this->names as $name) {
            foreach (array_unique([$name, trim((string) json_encode($name), '"')]) as $form) {
                $text = preg_replace('/(?:(?<![\p{L}\p{N}])|(?<=\\\\u[0-9a-fA-F]{4}))'.preg_quote($form, '/').'(?![\p{L}\p{N}])/u', self::SOMEONE, $text) ?? $text;
            }
        }

        return $text;
    }

    /** A stored user message without the messages this person wrote; '' when nothing else is left. */
    public function without(string $content): string
    {
        $now = (string) config('prompts.in_world_now');
        $held = (string) config('prompts.in_world_held');
        $header = '\[(?:local|im|group)\] ';
        $theirs = '(?:[^\n]*\('.preg_quote($this->personId, '/').'[^)\n]*\)|(?:'.implode('|', array_map(fn (string $name): string => preg_quote($name, '/'), $this->names)).'))';

        $left = preg_replace('/(?:^|(?<=\n))'.$header.$theirs.':\n.*?(?=\n\n'.$header.'|\n\n'.preg_quote($now, '/').'|\z)/siu', '', $content) ?? $content;

        // Their lines in the recent chat the connector gives with someone else's message.
        foreach ($this->names as $name) {
            $left = preg_replace('/^- '.preg_quote($name, '/').': .*\n?/miu', '', $left) ?? $left;
        }

        if ($left === $content) {
            return $this->unnamed($content);
        }

        $words = trim(str_replace([$now, $held], '', $left));

        return $words === '' ? '' : $this->unnamed(trim(preg_replace('/\n{3,}/', "\n\n", $left) ?? $left));
    }

    /** A summary without the sentences that speak of them. */
    public function withoutSentences(string $summary): string
    {
        $marked = $this->unnamed($summary);

        if ($marked === $summary && ! $this->firstNamed($summary)) {
            return $summary;
        }

        $mark = "\u{1}";
        $text = str_ireplace($this->personId, $mark, $summary);

        foreach ([...$this->names, ...array_filter([$this->firstName()])] as $name) {
            $text = preg_replace('/(?<![\p{L}\p{N}])'.preg_quote($name, '/').'(?![\p{L}\p{N}])/u', $mark, $text) ?? $text;
        }

        $kept = collect(explode("\n", $text))->map(function (string $line) use ($mark): ?string {
            if (! str_contains($line, $mark)) {
                return $line;
            }

            $sentences = collect(preg_split('/(?<=[.!?])\s+/u', $line) ?: [$line])->reject(fn (string $sentence): bool => str_contains($sentence, $mark));

            return $sentences->isEmpty() ? null : $sentences->implode(' ');
        })->reject(fn (?string $line): bool => $line === null);

        return trim($kept->implode("\n"));
    }

    private function firstNamed(string $text): bool
    {
        $first = $this->firstName();

        return $first !== null && preg_match('/(?<![\p{L}\p{N}])'.preg_quote($first, '/').'(?![\p{L}\p{N}])/u', $text) === 1;
    }

    /** Their first name when it is long enough not to be a common word by chance. */
    private function firstName(): ?string
    {
        $first = preg_split('/[\s.]+/', $this->names[0] ?? '')[0] ?? '';

        return mb_strlen($first) >= 4 ? $first : null;
    }
}
