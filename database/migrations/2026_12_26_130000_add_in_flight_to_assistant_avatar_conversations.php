<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The turn an in-world conversation is running (its message and the tools it already called), kept until
 * the turn ends: a turn cut by a restart leaves it for the next one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assistant_avatar_conversations', function (Blueprint $table) {
            $table->json('in_flight')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('assistant_avatar_conversations', function (Blueprint $table) {
            $table->dropColumn('in_flight');
        });
    }
};
