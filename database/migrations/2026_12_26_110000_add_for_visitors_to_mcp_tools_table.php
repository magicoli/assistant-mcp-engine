<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a stranger may make an assistant do in-world: a tool marked for visitors is the only kind a
 * visitor's message can use. Seeded with what the greeters used: talk, turn, walk, look who is around.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mcp_tools', function (Blueprint $table) {
            $table->boolean('for_visitors')->default(false)->after('always');
        });

        DB::table('mcp_tools')->where('server', 'opensim')
            ->whereIn('name', ['send_instant_message', 'look_at', 'walk_to', 'avatars_nearby', 'get_status', 'avatar_profile_get'])
            ->update(['for_visitors' => true]);
    }

    public function down(): void
    {
        Schema::table('mcp_tools', function (Blueprint $table) {
            $table->dropColumn('for_visitors');
        });
    }
};
