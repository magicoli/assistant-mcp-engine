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
        // Guarded: a host may already have its own avatar column for the same
        // filament-edit-profile feature - never overwrite it, and the later drop/re-add
        // migrations in this package's own history are guarded the same way, so this
        // converges on "the column exists" regardless of which side added it first.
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
