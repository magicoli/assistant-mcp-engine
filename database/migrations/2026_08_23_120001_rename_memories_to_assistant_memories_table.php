<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * See 2026_08_23_120000_rename_skills_to_assistant_skills_table for why: 'memories' is a
 * generic name a host app could already have for something unrelated, so Memory is renamed to
 * AssistantMemory. A new migration, not an edit to create_memories_table - that one already ran
 * in every environment this engine has ever been installed in.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('memories') && ! Schema::hasTable('assistant_memories')) {
            Schema::rename('memories', 'assistant_memories');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('assistant_memories') && ! Schema::hasTable('memories')) {
            Schema::rename('assistant_memories', 'memories');
        }
    }
};
