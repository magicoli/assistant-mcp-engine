<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * In-world messages a connector hands over to be answered on the queue, with the lines that go back to
 * it; and the turn that holds each conversation, with its last sign of life.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assistant_in_world_turns', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('assistant_avatar_conversation_id')->constrained(indexName: 'in_world_turns_conversation_foreign')->cascadeOnDelete();
            $table->string('message_id', 100)->nullable();
            $table->json('message');
            $table->string('status', 20)->default('queued');
            $table->ulid('answered_by')->nullable();
            $table->json('outputs')->nullable();
            $table->timestamps();

            $table->unique(['assistant_avatar_conversation_id', 'message_id'], 'in_world_turns_message_unique');
            $table->index(['assistant_avatar_conversation_id', 'status'], 'in_world_turns_status_index');
        });

        Schema::table('assistant_avatar_conversations', function (Blueprint $table) {
            $table->string('turn_owner', 40)->nullable();
            $table->timestamp('turn_beat_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('assistant_avatar_conversations', function (Blueprint $table) {
            $table->dropColumn(['turn_owner', 'turn_beat_at']);
        });
        Schema::dropIfExists('assistant_in_world_turns');
    }
};
