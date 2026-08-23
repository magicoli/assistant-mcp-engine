<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * 'skills' is exactly the kind of generic name a host app could already have for something
 * unrelated - the Skill model is renamed to AssistantSkill for the same reason (see also the
 * matching rename migrations for memories/mail_accounts/ai_model_options). A new migration,
 * not an edit to create_skills_table - that one already ran in every environment this engine
 * has ever been installed in, and a migration that already ran must never change shape under
 * it, or a fresh install and an existing one part ways on what actually happened.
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
