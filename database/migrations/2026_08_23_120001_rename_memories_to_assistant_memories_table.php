<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Renames the memories table to assistant_memories.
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
