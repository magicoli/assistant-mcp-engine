<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assistant_mcp_servers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assistant_id')->constrained('assistants')->cascadeOnDelete();
            // Prefix of the server's tool names.
            $table->string('name', 32);
            $table->string('url');
            $table->text('token')->nullable();
            $table->boolean('enabled')->default(true);
            $table->timestamps();

            $table->unique(['assistant_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_mcp_servers');
    }
};
