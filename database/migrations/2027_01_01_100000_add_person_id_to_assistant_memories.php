<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A memory about one person met in-world, found by their avatar id (see AssistantMemory::aboutPerson()). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assistant_memories', function (Blueprint $table) {
            $table->uuid('person_id')->nullable()->index()->after('category');
        });
    }

    public function down(): void
    {
        Schema::table('assistant_memories', function (Blueprint $table) {
            $table->dropIndex(['person_id']);
            $table->dropColumn('person_id');
        });
    }
};
