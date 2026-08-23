<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Guarded for the same reason as 2026_07_30_235241_add_avatar_url_to_users_table (a host
        // may already provide this column, or the earlier add-migration already did).
        $column = config('filament-edit-profile.avatar_column', 'avatar_url');
        if (! Schema::hasColumn('users', $column)) {
            Schema::table('users', function (Blueprint $table) use ($column) {
                $table->string($column)->nullable();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $column = config('filament-edit-profile.avatar_column', 'avatar_url');
        if (Schema::hasColumn('users', $column)) {
            Schema::table('users', function (Blueprint $table) use ($column) {
                $table->dropColumn($column);
            });
        }
    }
};
