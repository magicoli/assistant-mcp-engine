<?php

namespace Magicoli\AssistantMcpEngine\Models\Concerns;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Magicoli\AssistantMcpEngine\Models\Memory;

trait HasMemories
{
    /** Memories this user owns — see Memory::forContext() for who a memory actually applies to. */
    public function memories(): HasMany
    {
        return $this->hasMany(Memory::class, 'owner_user_id');
    }
}
