<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** An avatar gets every tool its connector offers. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assistant_avatars', function (Blueprint $table): void {
            $table->dropColumn(['tool_role', 'extra_tools']);
        });
    }

    public function down(): void
    {
        Schema::table('assistant_avatars', function (Blueprint $table): void {
            $table->string('tool_role')->nullable()->default('host')->after('connector_token');
            $table->json('extra_tools')->nullable()->after('tool_role');
        });
    }
};
