<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assistant_mcp_servers', function (Blueprint $table) {
            // Seconds a tool call may take on this server (null: the default).
            $table->unsignedSmallInteger('timeout')->nullable()->after('token_type');
        });
    }

    public function down(): void
    {
        Schema::table('assistant_mcp_servers', function (Blueprint $table) {
            $table->dropColumn('timeout');
        });
    }
};
