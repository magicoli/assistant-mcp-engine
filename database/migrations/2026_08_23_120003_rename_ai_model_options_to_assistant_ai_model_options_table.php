<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Renames the ai_model_options table to assistant_ai_model_options.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ai_model_options') && ! Schema::hasTable('assistant_ai_model_options')) {
            Schema::rename('ai_model_options', 'assistant_ai_model_options');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('assistant_ai_model_options') && ! Schema::hasTable('ai_model_options')) {
            Schema::rename('assistant_ai_model_options', 'ai_model_options');
        }
    }
};
