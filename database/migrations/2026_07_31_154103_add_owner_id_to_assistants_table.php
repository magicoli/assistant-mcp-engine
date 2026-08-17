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
        Schema::table('assistants', function (Blueprint $table) {
            $table->foreignId('owner_id')->nullable()->after('slug')
                ->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('assistants', function (Blueprint $table) {
            $table->dropConstrainedForeignId('owner_id');
        });
    }
};
