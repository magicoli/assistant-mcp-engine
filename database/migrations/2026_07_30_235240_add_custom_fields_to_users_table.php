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
        // Guarded: 'users' is a standard/shared table a host almost always already provides -
        // this only adds the column when it isn't already there under a different origin.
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
