<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Does nothing: avatars now live in Media Library (HasAvatarMedia), but the users.avatar_url column
     * may belong to the host (it is shared with filament-edit-profile), and dropping it would delete the
     * host's avatars.
     */
    public function up(): void
    {
        //
    }

    public function down(): void
    {
        //
    }
};
