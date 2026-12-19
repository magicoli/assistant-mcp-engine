<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Addresses every mail sent from the account goes to in bcc, comma-separated. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assistant_mail_accounts', function (Blueprint $table) {
            $table->string('always_bcc')->nullable()->after('sent_folder');
        });
    }

    public function down(): void
    {
        Schema::table('assistant_mail_accounts', function (Blueprint $table) {
            $table->dropColumn('always_bcc');
        });
    }
};
