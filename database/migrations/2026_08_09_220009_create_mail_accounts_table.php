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
        Schema::create('mail_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            $table->string('label');
            $table->string('type');
            $table->text('context')->nullable();

            $table->string('from_name');
            $table->string('from_address');

            $table->string('imap_host');
            $table->unsignedSmallInteger('imap_port')->default(993);
            $table->string('imap_encryption')->default('ssl');
            $table->string('imap_username');
            // text, not string(255): the 'encrypted' cast's AES-256-CBC output is long.
            $table->text('imap_password');

            $table->string('smtp_host');
            $table->unsignedSmallInteger('smtp_port')->default(587);
            $table->string('smtp_encryption')->default('tls');
            $table->string('smtp_username');
            $table->text('smtp_password');

            $table->text('signature')->nullable();
            $table->string('templates_folder')->nullable();
            $table->string('drafts_folder')->nullable();
            $table->string('sent_folder')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('mail_accounts');
    }
};
