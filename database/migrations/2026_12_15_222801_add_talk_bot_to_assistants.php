<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An assistant reachable from Nextcloud Talk: the webhook bot's shared secret, and which Talk
 * conversation continues which conversation of the assistant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assistants', function (Blueprint $table) {
            $table->text('talk_secret')->nullable()->after('nextcloud_password');
        });

        Schema::create('talk_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assistant_id')->constrained()->cascadeOnDelete();
            $table->string('token');
            $table->string('conversation_id')->nullable();
            $table->timestamps();
            $table->unique(['assistant_id', 'token']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('talk_conversations');

        Schema::table('assistants', function (Blueprint $table) {
            $table->dropColumn('talk_secret');
        });
    }
};
