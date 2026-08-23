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
        // Guarded: 'assistants' is a standard table this engine expects to exist - a host may
        // provide it itself (its own Assistant concept, wired into its own tenancy) rather than
        // taking the package's bare id+timestamps starting point.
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
