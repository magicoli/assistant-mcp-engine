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
        // Skipped when the column already exists.
        if (! Schema::hasColumn('users', 'custom_fields')) {
            Schema::table('users', function (Blueprint $table) {
                $table->json('custom_fields')->nullable();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('users', 'custom_fields')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('custom_fields');
            });
        }
    }
};
