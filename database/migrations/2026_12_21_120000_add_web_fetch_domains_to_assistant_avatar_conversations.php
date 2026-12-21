<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assistant_avatar_conversations', function (Blueprint $table) {
            // Domains of the links the avatar's handler wrote in this conversation.
            $table->json('web_fetch_domains')->nullable()->after('pending');
        });
    }

    public function down(): void
    {
        Schema::table('assistant_avatar_conversations', function (Blueprint $table) {
            $table->dropColumn('web_fetch_domains');
        });
    }
};
