<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('assistants', function (Blueprint $table) {
            $table->string('name')->nullable()->after('id');
            $table->string('slug')->nullable()->unique()->after('name');
        });

        // Backfill any pre-existing rows (dev data only, before tenancy existed) before
        // tightening the columns to not-null below.
        foreach (DB::table('assistants')->whereNull('name')->get() as $assistant) {
            DB::table('assistants')->where('id', $assistant->id)->update([
                'name' => $name = "Assistant {$assistant->id}",
                'slug' => Str::slug($name),
            ]);
        }

        Schema::table('assistants', function (Blueprint $table) {
            $table->string('name')->nullable(false)->change();
            $table->string('slug')->nullable(false)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('assistants', function (Blueprint $table) {
            $table->dropColumn(['name', 'slug']);
        });
    }
};
