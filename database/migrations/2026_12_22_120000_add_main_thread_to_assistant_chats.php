<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assistant_chats', function (Blueprint $table) {
            // The conversation every channel of the person continues with the assistant.
            $table->uuid('main_conversation_id')->nullable()->after('assistant_id');
            // Summary of its messages up to summarized_until (a message id, ordered), no longer sent verbatim.
            $table->text('summary')->nullable()->after('main_conversation_id');
            $table->uuid('summarized_until')->nullable()->after('summary');
        });
    }

    public function down(): void
    {
        Schema::table('assistant_chats', function (Blueprint $table) {
            $table->dropColumn(['main_conversation_id', 'summary', 'summarized_until']);
        });
    }
};
