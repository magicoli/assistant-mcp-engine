<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * assistant_assistant_skill becomes the list of skills each assistant uses. A user-owned skill without
 * any row used to apply to every assistant: it goes on the list of each assistant its owner reaches
 * (owned, member of, or all for an administrator), so nobody gains or loses a skill.
 *
 * Keep this file name: an app that already ran it under that name has skills on no list on purpose,
 * and the migrator skips it there.
 */
return new class extends Migration
{
    public function up(): void
    {
        $teamKey = config('permission.column_names.team_foreign_key');
        $morphKey = config('permission.column_names.model_morph_key');

        $skills = DB::table('assistant_skills')
            ->join('users', 'users.id', '=', 'assistant_skills.owner_user_id')
            ->whereNotExists(fn (Builder $query) => $query->from('assistant_assistant_skill')->whereColumn('assistant_assistant_skill.assistant_skill_id', 'assistant_skills.id'))
            ->get(['assistant_skills.id', 'assistant_skills.owner_user_id', 'users.is_admin']);

        foreach ($skills as $skill) {
            $assistants = DB::table('assistants')
                ->when(! $skill->is_admin, fn (Builder $query) => $query->where(fn (Builder $reached) => $reached
                    ->where('owner_id', $skill->owner_user_id)
                    ->orWhereIn('id', DB::table(config('permission.table_names.model_has_roles'))
                        ->where('model_type', (new (config('auth.providers.users.model')))->getMorphClass())
                        ->where($morphKey, $skill->owner_user_id)
                        ->select($teamKey))))
                ->pluck('id');

            DB::table('assistant_assistant_skill')->insert($assistants->map(fn (int $assistantId): array => [
                'assistant_id' => $assistantId,
                'assistant_skill_id' => $skill->id,
                'created_at' => now(),
                'updated_at' => now(),
            ])->all());
        }
    }

    /**
     * Nothing to undo: read the former way, a skill limited to these assistants applies to the same ones.
     */
    public function down(): void {}
};
