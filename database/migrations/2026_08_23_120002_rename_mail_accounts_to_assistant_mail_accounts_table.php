<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Renames the mail_accounts table to assistant_mail_accounts.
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
