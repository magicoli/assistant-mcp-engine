<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The kind of work a task was handed as, and the model that ran it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assistant_tasks', function (Blueprint $table) {
            $table->string('kind')->nullable()->after('brief');
            $table->string('model')->nullable()->after('kind');
        });
    }

    public function down(): void
    {
        Schema::table('assistant_tasks', function (Blueprint $table) {
            $table->dropColumn(['kind', 'model']);
        });
    }
};
