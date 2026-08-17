<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('memories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->foreignId('owner_assistant_id')->nullable()->constrained('assistants')->cascadeOnDelete();
            // Scope restriction for a user-owned memory only — never set on an
            // assistant-owned row (that's already scoped to its own owner_assistant_id).
            // Null means "applies to all of the owning user's own assistants". Same
            // pattern and rationale as Skill's own assistant_id column.
            $table->foreignId('assistant_id')->nullable()->constrained('assistants')->cascadeOnDelete();
            // Plain string + a curated Select in the form, not a DB enum — see Memory's own
            // class docblock for the current curated values. Adding a new one later is a
            // lang/Select change, not a migration.
            $table->string('category')->default('topics');
            $table->string('name');
            $table->string('slug');
            $table->text('description');
            $table->longText('content');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            // Not a DB-level unique() — see Skill's own migration comment for why a
            // composite index over two columns where exactly one is always NULL can't
            // enforce this. Enforced instead in Memory::booted(). Plain index below is
            // for lookup performance only.
            $table->index(['owner_user_id', 'owner_assistant_id', 'slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memories');
    }
};
