<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assistant_avatars', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assistant_id')->constrained('assistants')->cascadeOnDelete();

            $table->string('login_uri');
            $table->string('first_name');
            $table->string('last_name');
            // text, not string(255): the 'encrypted' cast's output is long.
            $table->text('password');
            $table->string('start_location')->default('last');

            $table->string('connector_url');
            $table->text('connector_token')->nullable();
            $table->string('tool_role')->nullable()->default('host');
            $table->json('extra_tools')->nullable();

            $table->string('group_tag')->nullable();
            $table->string('hover_text')->nullable();

            $table->boolean('wake_on_first_name')->default(false);
            $table->unsignedInteger('follow_up_seconds')->default(0);
            $table->decimal('spending_cap', 10, 2)->nullable();

            $table->boolean('enabled')->default(true);
            $table->timestamps();

            // One character may have accounts on several grids: grid and name together identify it.
            $table->unique(['assistant_id', 'login_uri', 'first_name', 'last_name'], 'assistant_avatars_identity_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_avatars');
    }
};
