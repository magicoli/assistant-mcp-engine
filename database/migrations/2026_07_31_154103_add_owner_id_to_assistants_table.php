<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Nullable, and nullOnDelete rather than cascade: deleting a user must never take their
     * Assistant (and everything under it) with them — an ownerless Assistant is a state an
     * admin can fix, a deleted one isn't.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('assistants', 'owner_id')) {
            Schema::table('assistants', function (Blueprint $table) {
                $table->foreignId('owner_id')->nullable()->after('slug')
                    ->constrained('users')->nullOnDelete();
            });
        }
    }

    /** Never drops a column this migration may not have added itself. */
    public function down(): void
    {
        //
    }
};
