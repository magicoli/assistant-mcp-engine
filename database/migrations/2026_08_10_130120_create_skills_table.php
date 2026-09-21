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

            // No unique() on owner_user_id/owner_assistant_id/slug: exactly one owner column is always NULL, and
            // SQL never treats two NULLs as equal, so the index would not enforce anything. AssistantSkill::booted()
            // enforces it; this plain index is for lookups.
            $table->index(['owner_user_id', 'owner_assistant_id', 'slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('skills');
    }
};
