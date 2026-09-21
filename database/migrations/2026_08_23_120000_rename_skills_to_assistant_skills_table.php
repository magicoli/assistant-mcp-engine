<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Renames the skills table to assistant_skills.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('skills') && ! Schema::hasTable('assistant_skills')) {
            Schema::rename('skills', 'assistant_skills');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('assistant_skills') && ! Schema::hasTable('skills')) {
            Schema::rename('assistant_skills', 'skills');
        }
    }
};
