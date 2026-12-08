<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assistant_avatar_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assistant_avatar_id')->constrained('assistant_avatars')->cascadeOnDelete();

            // The connector's conversation key: local, im-<uuid>, group-<uuid>...
            $table->string('key', 100);
            $table->uuid('conversation_id')->nullable();

            // Summary of the messages up to summarized_until (a message id, ordered), no longer sent verbatim.
            $table->text('summary')->nullable();
            $table->uuid('summarized_until')->nullable();

            // Messages that arrived while this conversation was busy, for its next turn.
            $table->json('pending')->nullable();

            $table->timestamps();

            $table->unique(['assistant_avatar_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_avatar_conversations');
    }
};
