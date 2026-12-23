<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assistant_avatars', function (Blueprint $table) {
            // What the avatar's viewer last announced, and when.
            $table->json('viewer')->nullable();
            $table->timestamp('viewer_seen_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('assistant_avatars', function (Blueprint $table) {
            $table->dropColumn(['viewer', 'viewer_seen_at']);
        });
    }
};
