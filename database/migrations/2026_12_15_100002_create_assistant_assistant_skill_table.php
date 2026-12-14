<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The assistants a user-owned skill is limited to, none meaning all of the user's. The limits come from
 * the single assistant_skills.assistant_id, or from the `assistant_skill` pivot of an app that already
 * had one.
 */
return new class extends Migration
{
    public function up(): void
    {
        $limits = $this->limits();

        if (Schema::hasColumn('assistant_skills', 'assistant_id')) {
            // Read from the database: the key kept the name it had before the table was renamed.
            $foreignKey = collect(Schema::getForeignKeys('assistant_skills'))->firstWhere('columns', ['assistant_id']);

            Schema::table('assistant_skills', function (Blueprint $table) use ($foreignKey) {
                $table->dropForeign($foreignKey['name'] ?? ['assistant_id']);
                $table->dropColumn('assistant_id');
            });
        }

        Schema::dropIfExists('assistant_skill');

        Schema::create('assistant_assistant_skill', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assistant_id')->constrained('assistants')->cascadeOnDelete();
            $table->foreignId('assistant_skill_id')->constrained('assistant_skills')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['assistant_id', 'assistant_skill_id'], 'assistant_assistant_skill_unique');
        });

        DB::table('assistant_assistant_skill')->insert($limits->map(fn (object $limit): array => [
            'assistant_id' => $limit->assistant_id,
            'assistant_skill_id' => $limit->skill_id,
            'created_at' => now(),
            'updated_at' => now(),
        ])->all());
    }

    /** @return Collection<int, object{assistant_id: int, skill_id: int}> */
    private function limits(): Collection
    {
        return match (true) {
            Schema::hasTable('assistant_skill') => DB::table('assistant_skill')->orderBy('id')->get(['assistant_id', 'skill_id']),
            Schema::hasColumn('assistant_skills', 'assistant_id') => DB::table('assistant_skills')->whereNotNull('assistant_id')->get(['assistant_id', 'id as skill_id']),
            default => collect(),
        };
    }

    /** One assistant per skill again: only the first of several is kept. */
    public function down(): void
    {
        $limits = DB::table('assistant_assistant_skill')->orderBy('id')->get()->unique('assistant_skill_id');

        Schema::drop('assistant_assistant_skill');

        Schema::table('assistant_skills', function (Blueprint $table) {
            $table->foreignId('assistant_id')->nullable()->after('owner_assistant_id')->constrained('assistants')->cascadeOnDelete();
        });

        $limits->each(fn (object $limit) => DB::table('assistant_skills')->where('id', $limit->assistant_skill_id)->update(['assistant_id' => $limit->assistant_id]));
    }
};
