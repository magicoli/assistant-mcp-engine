<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assistant_mcp_servers', function (Blueprint $table) {
            // Signs in with the assistant's Nextcloud login and app password instead of the token.
            $table->boolean('nextcloud_account')->default(false)->after('token');
        });
    }

    public function down(): void
    {
        Schema::table('assistant_mcp_servers', function (Blueprint $table) {
            $table->dropColumn('nextcloud_account');
        });
    }
};
