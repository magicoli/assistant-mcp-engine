<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Skipped when the host already has an 'assistants' table.
        if (! Schema::hasTable('assistants')) {
            Schema::create('assistants', function (Blueprint $table) {
                $table->id();
                $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations. Never drops a table this migration may not have created itself.
     */
    public function down(): void
    {
        //
    }
};
