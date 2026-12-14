<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Rows written before the engine existed name the app's own classes: an assistant's pictures, the agent
 * and the participant of a conversation. Nothing finds them again under the engine's names otherwise.
 */
return new class extends Migration
{
    public function up(): void
    {
        $messages = config('ai.conversations.tables.messages', 'agent_conversation_messages');
        $conversations = config('ai.conversations.tables.conversations', 'agent_conversations');

        foreach ([
            ['media', 'model_type', 'Models\\Assistant'],
            [$conversations, 'participant_type', 'Models\\AssistantChat'],
            [$messages, 'participant_type', 'Models\\AssistantChat'],
            [$messages, 'agent', 'Ai\\Agents\\PersonalAssistant'],
        ] as [$table, $column, $class]) {
            DB::table($table)->where($column, "App\\{$class}")->update([$column => "Magicoli\\AssistantMcpEngine\\{$class}"]);
        }
    }

    /** Nothing to undo: the engine's earlier versions use the same names. */
    public function down(): void {}
};
