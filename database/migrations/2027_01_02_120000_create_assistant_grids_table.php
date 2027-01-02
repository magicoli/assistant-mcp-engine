<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The grids whose do-not-follow list is shared (see AssistantGrid), and who is heard again by one owner's assistants only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assistant_grids', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->string('login_uri');
            $table->string('url');
            $table->text('key');
            $table->text('secret');
            $table->unsignedBigInteger('last_event')->nullable();
            $table->timestamp('last_event_at')->nullable();
            $table->timestamps();
        });

        Schema::table('assistant_ignored_people', function (Blueprint $table) {
            $table->dropColumn('warned_at');
            $table->foreignId('grid_id')->nullable()->after('name')->constrained('assistant_grids')->nullOnDelete();
            $table->string('scope', 20)->default('server')->after('grid_id');
            $table->timestamp('asked_at')->nullable()->after('scope');
        });

        Schema::create('assistant_ignored_person_owners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ignored_person_id')->constrained('assistant_ignored_people')->cascadeOnDelete();
            $table->unsignedBigInteger('owner_id');
            $table->timestamp('warned_at')->nullable();
            $table->timestamp('lifted_at')->nullable();
            $table->timestamps();
            $table->unique(['ignored_person_id', 'owner_id'], 'ignored_person_owner_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_ignored_person_owners');
        Schema::table('assistant_ignored_people', function (Blueprint $table) {
            $table->dropConstrainedForeignId('grid_id');
            $table->dropColumn(['scope', 'asked_at']);
            $table->timestamp('warned_at')->nullable();
        });
        Schema::dropIfExists('assistant_grids');
    }
};
