<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The one assistant an MCP token may reach, for API tokens and OAuth access tokens alike.
 */
return new class extends Migration
{
    /** @var list<string> */
    private array $tables = ['personal_access_tokens', 'oauth_access_tokens'];

    public function up(): void
    {
        foreach ($this->tables as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->foreignId('assistant_id')->nullable()->constrained()->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropConstrainedForeignId('assistant_id');
            });
        }
    }
};
