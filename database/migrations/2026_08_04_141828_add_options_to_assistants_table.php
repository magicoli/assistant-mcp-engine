<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('assistants', 'options')) {
            Schema::table('assistants', function (Blueprint $table) {
                $table->json('options')->nullable();
            });
        }
    }

    /** Never drops a column this migration may not have added itself. */
    public function down(): void
    {
        //
    }
};
