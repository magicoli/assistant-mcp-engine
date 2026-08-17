<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_model_options', function (Blueprint $table) {
            $table->id();
            // Optional — falls back to "{provider label} / {model}" when blank, see the
            // model's own displayLabel accessor.
            $table->string('label')->nullable();
            $table->string('provider');
            $table->string('model');
            // Exactly one row app-wide, enforced in AiModelOption::markAsDefault()/
            // markAsFailover() (an unset-others-then-set transaction), never by editing these
            // two directly — see the Admin resource's own row actions.
            $table->boolean('is_default')->default(false);
            $table->boolean('is_failover')->default(false);
            // Whether an assistant/user can pick this as their OWN override — the default and
            // failover rows are always pickable regardless of this flag.
            $table->boolean('is_available')->default(true);
            $table->timestamps();

            $table->unique(['provider', 'model']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_model_options');
    }
};
