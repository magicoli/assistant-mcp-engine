<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assistant_chats', function (Blueprint $table) {
            // Domains of the links the assistant's owner gave, on any channel.
            $table->json('web_fetch_domains')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('assistant_chats', function (Blueprint $table) {
            $table->dropColumn('web_fetch_domains');
        });
    }
};
