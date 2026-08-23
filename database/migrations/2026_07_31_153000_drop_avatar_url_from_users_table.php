<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Avatars now live in Media Library (Magicoli\AssistantMcpEngine\Models\Concerns\HasAvatarMedia), shared by User
     * and Assistant. Keeping the column would leave two places claiming to hold the avatar.
     *
     * No-op by design: on a fresh install this ran between two of the package's own "add"
     * migrations, netting out to "column exists" either way. On a host that provides this same
     * column itself (avatar_column is shared with filament-edit-profile, so the name and
     * purpose genuinely coincide), dropping it here would destroy real data the moment this
     * package's migrations first run against an app that already had users with avatars -
     * there is no reliable way from here to tell "the earlier add-migration in this same run
     * created it" apart from "the host already had it". Leaving the column alone is the only
     * safe choice.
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
