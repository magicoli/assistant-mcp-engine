<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The viewer keeps an avatar's active group and its title. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assistant_avatars', function (Blueprint $table): void {
            $table->dropColumn('group_tag');
        });
    }

    public function down(): void
    {
        Schema::table('assistant_avatars', function (Blueprint $table): void {
            $table->string('group_tag')->nullable()->after('extra_tools');
        });
    }
};
