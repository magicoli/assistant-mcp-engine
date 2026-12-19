<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Nextcloud account an assistant's file space lives in: its login and an app password.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assistants', function (Blueprint $table) {
            $table->string('nextcloud_login')->nullable()->after('options');
            $table->text('nextcloud_password')->nullable()->after('nextcloud_login');
        });
    }

    public function down(): void
    {
        Schema::table('assistants', function (Blueprint $table) {
            $table->dropColumn(['nextcloud_login', 'nextcloud_password']);
        });
    }
};
