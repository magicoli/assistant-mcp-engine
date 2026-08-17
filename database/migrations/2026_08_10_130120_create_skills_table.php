<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('skills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->foreignId('owner_assistant_id')->nullable()->constrained('assistants')->cascadeOnDelete();
            // Scope restriction for a user-owned skill only — never set on an
            // assistant-owned row (that's already scoped to its own owner_assistant_id).
            // Null means "applies to all of the owning user's own assistants".
            $table->foreignId('assistant_id')->nullable()->constrained('assistants')->cascadeOnDelete();
            $table->string('name');
            $table->string('slug');
            $table->text('description');
            $table->longText('content');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            // Not a DB-level unique() here: a composite index over owner_user_id/
            // owner_assistant_id/slug can't enforce per-owner uniqueness, since exactly
            // one of the two owner columns is always NULL (see Skill::booted()) and SQL
            // never considers one NULL equal to another for uniqueness purposes — every
            // row would look distinct to the index regardless of slug. Enforced instead
            // in Skill::booted() via an explicit whereNull()-aware query, and mirrored in
            // SkillForm's own validation for immediate UI feedback. Plain index below is
            // for lookup performance only.
            $table->index(['owner_user_id', 'owner_assistant_id', 'slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('skills');
    }
};
