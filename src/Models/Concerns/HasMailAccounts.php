<?php

namespace Magicoli\AssistantMcpEngine\Models\Concerns;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Magicoli\AssistantMcpEngine\Models\AssistantMailAccount;

trait HasMailAccounts
{
    /**
     * Per-user, not per-Assistant — deliberately, for now: mail is something a person
     * brings with them across whichever Assistant they're working in, not something an
     * Assistant itself owns.
     */
    public function mailAccounts(): HasMany
    {
        return $this->hasMany(AssistantMailAccount::class);
    }
}
