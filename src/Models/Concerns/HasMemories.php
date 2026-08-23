<?php

namespace Magicoli\AssistantMcpEngine\Models\Concerns;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Magicoli\AssistantMcpEngine\Models\AssistantMemory;

trait HasMemories
{
    /** Memories this user owns — see AssistantMemory::forContext() for who a memory actually applies to. */
    public function memories(): HasMany
    {
        return $this->hasMany(AssistantMemory::class, 'owner_user_id');
    }
}
