<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assistant_cameras', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('name');
            // What the camera's viewer last announced, and when.
            $table->json('viewer')->nullable();
            $table->timestamp('viewer_seen_at')->nullable();
            $table->timestamps();
        });

        Schema::create('assistant_assistant_camera', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assistant_id')->constrained('assistants')->cascadeOnDelete();
            $table->foreignId('assistant_camera_id')->constrained('assistant_cameras')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['assistant_id', 'assistant_camera_id'], 'assistant_assistant_camera_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_assistant_camera');
        Schema::dropIfExists('assistant_cameras');
    }
};
