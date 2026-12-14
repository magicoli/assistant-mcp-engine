<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The earlier versions of each memory. An app that already kept them in `memory_revisions` gets them
 * back here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assistant_memory_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assistant_memory_id')->constrained('assistant_memories')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('category');
            $table->string('name');
            $table->text('description');
            $table->longText('content');
            $table->boolean('is_active');
            $table->timestamps();
        });

        if (Schema::hasTable('memory_revisions')) {
            $kept = ['id', 'user_id', 'category', 'name', 'description', 'content', 'is_active', 'created_at', 'updated_at'];

            DB::table('assistant_memory_revisions')->insertUsing(
                ['assistant_memory_id', ...$kept],
                DB::table('memory_revisions')->select(['memory_id', ...$kept]),
            );

            Schema::drop('memory_revisions');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_memory_revisions');
    }
};
