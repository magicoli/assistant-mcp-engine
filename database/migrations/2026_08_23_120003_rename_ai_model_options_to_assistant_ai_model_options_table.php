<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * See 2026_08_23_120000_rename_skills_to_assistant_skills_table for why: 'ai_model_options' is a
 * generic name a host app could already have for something unrelated, so AiModelOption is
 * renamed to AssistantAiModelOption. A new migration, not an edit to
 * create_ai_model_options_table - that one already ran in every environment this engine has
 * ever been installed in.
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
