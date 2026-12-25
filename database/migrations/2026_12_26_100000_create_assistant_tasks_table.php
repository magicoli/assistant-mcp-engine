<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assistant_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assistant_id')->constrained('assistants')->cascadeOnDelete();
            $table->foreignId('assistant_avatar_id')->nullable()->constrained('assistant_avatars')->nullOnDelete();
            // Who asked, and where: name, id, channel, conversation key.
            $table->json('requester')->nullable();
            // The conversation the report goes back to: an AssistantChat or an AssistantAvatarConversation.
            $table->nullableMorphs('holder');
            $table->text('brief');
            $table->string('status')->default('queued');
            $table->text('report')->nullable();
            $table->uuid('conversation_id')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['assistant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_tasks');
    }
};
