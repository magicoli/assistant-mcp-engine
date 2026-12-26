<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An avatar row may only say who an assistant is in-world (an account someone drives by hand, a bot not
 * connected yet): disabled, with no password and no connector.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assistant_avatars', function (Blueprint $table) {
            $table->text('password')->nullable()->change();
            $table->string('connector_url')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('assistant_avatars', function (Blueprint $table) {
            $table->text('password')->nullable(false)->change();
            $table->string('connector_url')->nullable(false)->change();
        });
    }
};
