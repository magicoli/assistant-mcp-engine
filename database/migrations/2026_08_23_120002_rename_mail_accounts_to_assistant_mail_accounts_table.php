<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * See 2026_08_23_120000_rename_skills_to_assistant_skills_table for why: 'mail_accounts' is a
 * generic name a host app could already have for something unrelated, so MailAccount is renamed
 * to AssistantMailAccount. A new migration, not an edit to create_mail_accounts_table - that one
 * already ran in every environment this engine has ever been installed in.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mail_accounts') && ! Schema::hasTable('assistant_mail_accounts')) {
            Schema::rename('mail_accounts', 'assistant_mail_accounts');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('assistant_mail_accounts') && ! Schema::hasTable('mail_accounts')) {
            Schema::rename('assistant_mail_accounts', 'mail_accounts');
        }
    }
};
