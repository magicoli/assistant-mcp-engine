<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assistant_mcp_servers', function (Blueprint $table) {
            // How the token is sent: 'bearer', or 'basic' for a "login:password" token.
            $table->string('token_type', 16)->default('bearer')->after('token');
        });
    }

    public function down(): void
    {
        Schema::table('assistant_mcp_servers', function (Blueprint $table) {
            $table->dropColumn('token_type');
        });
    }
};
