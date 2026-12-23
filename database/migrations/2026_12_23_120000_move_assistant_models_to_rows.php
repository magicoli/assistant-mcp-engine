<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * An assistant's own default and failover models become rows of its Models table ('ai.models'), for
 * every channel. The provider and model the admin form used to write ('ai.default', 'ai.model' and
 * their {provider: model} map in 'ai.models') were read by nothing: they go. down() puts the
 * every-channel rows back and drops the others.
 */
return new class extends Migration
{
    private const KEYS = ['conversation' => 'default_option_id', 'failover' => 'failover_option_id'];

    public function up(): void
    {
        $this->rewrite(function (array $ai): array {
            $rows = array_is_list($ai['models'] ?? []) ? ($ai['models'] ?? []) : [];
            unset($ai['default'], $ai['model'], $ai['models']);

            foreach (self::KEYS as $use => $key) {
                if (filled($ai[$key] ?? null)) {
                    $rows[] = ['use' => $use, 'scope' => 'all', 'option_id' => (int) $ai[$key]];
                }

                unset($ai[$key]);
            }

            return $rows === [] ? $ai : [...$ai, 'models' => $rows];
        });
    }

    public function down(): void
    {
        $this->rewrite(function (array $ai): array {
            foreach (self::KEYS as $use => $key) {
                $row = collect($ai['models'] ?? [])->first(fn (array $row): bool => $row['use'] === $use && $row['scope'] === 'all');

                if ($row) {
                    $ai[$key] = $row['option_id'];
                }
            }

            unset($ai['models']);

            return $ai;
        });
    }

    /**
     * @param  Closure(array<string, mixed>): array<string, mixed>  $change  the 'ai' options of one assistant
     */
    private function rewrite(Closure $change): void
    {
        DB::table('assistants')->whereNotNull('options')->orderBy('id')->each(function (object $assistant) use ($change): void {
            $options = json_decode($assistant->options, true) ?: [];

            if (! is_array($options['ai'] ?? null)) {
                return;
            }

            $changed = [...$options, 'ai' => $change($options['ai'])];

            if ($changed !== $options) {
                DB::table('assistants')->where('id', $assistant->id)->update(['options' => json_encode($changed)]);
            }
        });
    }
};
