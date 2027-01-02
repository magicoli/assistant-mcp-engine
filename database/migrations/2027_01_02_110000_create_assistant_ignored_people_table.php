<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The people no assistant listens to, at their own request (see AssistantIgnoredPerson). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assistant_ignored_people', function (Blueprint $table) {
            $table->id();
            $table->uuid('person_id')->unique();
            $table->string('name', 100);
            $table->timestamp('warned_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_ignored_people');
    }
};
