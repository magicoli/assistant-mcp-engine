<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Magicoli\AssistantMcpEngine\Models\AssistantChat;

/**
 * Chat conversations belong to a user and an assistant together. Those that only name their user stay
 * as they are, and no assistant reopens them.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Already there, with its conversations, in an app that had it before the engine.
        if (Schema::hasTable('assistant_chats')) {
            return;
        }

        Schema::create('assistant_chats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('assistant_id')->constrained('assistants')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'assistant_id']);
        });
    }

    /** Gives the conversations back to their user. */
    public function down(): void
    {
        $tables = [
            config('ai.conversations.tables.conversations', 'agent_conversations'),
            config('ai.conversations.tables.messages', 'agent_conversation_messages'),
        ];

        $userType = (new (config('auth.providers.users.model')))->getMorphClass();

        foreach (DB::table('assistant_chats')->pluck('user_id', 'id') as $chatId => $userId) {
            foreach ($tables as $table) {
                DB::table($table)
                    ->where('participant_type', (new AssistantChat)->getMorphClass())
                    ->where('participant_id', $chatId)
                    ->update(['participant_type' => $userType, 'participant_id' => $userId]);
            }
        }

        Schema::dropIfExists('assistant_chats');
    }
};
