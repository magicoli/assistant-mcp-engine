<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A memory lives in one assistant. One that applied to all of its user's assistants goes to the first of
 * them, and each other one gets its own copy. A user without any assistant keeps it as it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        $shared = DB::table('assistant_memories')->whereNotNull('owner_user_id')->whereNull('assistant_id')->orderBy('id')->get();

        foreach ($shared->groupBy('owner_user_id') as $userId => $memories) {
            $assistants = $this->assistantsOf($userId);

            if (! $first = $assistants->shift()) {
                continue;
            }

            foreach ($memories as $memory) {
                DB::table('assistant_memories')->where('id', $memory->id)->update(['assistant_id' => $first]);

                // content is copied encrypted, as stored
                $copy = collect((array) $memory)->except('id')->all();
                DB::table('assistant_memories')->insert($assistants->map(fn (int $id): array => [...$copy, 'assistant_id' => $id])->all());
            }
        }
    }

    /** @return Collection<int, int> the assistants this user owns or is a member of */
    private function assistantsOf(int $userId): Collection
    {
        $columns = config('permission.column_names');

        $member = DB::table(config('permission.table_names.model_has_roles'))
            ->where('model_type', (new (config('auth.providers.users.model')))->getMorphClass())
            ->where($columns['model_morph_key'] ?? 'model_id', $userId)
            ->select($columns['team_foreign_key'] ?? 'team_id');

        return DB::table('assistants')->where('owner_id', $userId)->orWhereIn('id', $member)->orderBy('id')->pluck('id');
    }

    /** Nothing to undo: the earlier code reads a memory that names its assistant. */
    public function down(): void {}
};
