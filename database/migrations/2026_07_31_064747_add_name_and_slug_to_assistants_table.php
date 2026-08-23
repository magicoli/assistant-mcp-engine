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
        // Guarded: a host providing its own 'assistants' table (see create_assistants_table)
        // may already have name/slug in whatever shape it chose.
        if (! Schema::hasColumn('assistants', 'name') || ! Schema::hasColumn('assistants', 'slug')) {
            Schema::table('assistants', function (Blueprint $table) {
                if (! Schema::hasColumn('assistants', 'name')) {
                    $table->string('name')->nullable()->after('id');
                }
                if (! Schema::hasColumn('assistants', 'slug')) {
                    $table->string('slug')->nullable()->unique()->after('name');
                }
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
    }

    /**
     * Reverse the migrations. Never drops a column this migration may not have added itself.
     */
    public function down(): void
    {
        //
    }
};
