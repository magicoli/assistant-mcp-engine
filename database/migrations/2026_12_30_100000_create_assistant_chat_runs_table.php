<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chat turns a chat app asked for (see HermesController): the run, run on the queue, and the events it
 * streamed, numbered so that a client that connects late or comes back reads them again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assistant_chat_runs', function (Blueprint $table) {
            $table->string('id', 40)->primary();
            $table->foreignId('assistant_chat_id')->constrained(indexName: 'chat_runs_chat_foreign')->cascadeOnDelete();
            $table->string('conversation_id', 36)->nullable();
            $table->string('status', 20)->default('queued');
            $table->longText('output')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('assistant_chat_run_events', function (Blueprint $table) {
            $table->id();
            $table->string('run_id', 40);
            $table->unsignedInteger('seq');
            $table->string('event', 40);
            $table->json('data');
            $table->timestamp('created_at')->nullable();

            $table->foreign('run_id', 'chat_run_events_run_foreign')->references('id')->on('assistant_chat_runs')->cascadeOnDelete();
            $table->unique(['run_id', 'seq'], 'chat_run_events_seq_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_chat_run_events');
        Schema::dropIfExists('assistant_chat_runs');
    }
};
