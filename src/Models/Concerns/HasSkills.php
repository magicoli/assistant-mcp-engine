<?php

namespace Magicoli\AssistantMcpEngine\Models\Concerns;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Magicoli\AssistantMcpEngine\Models\AssistantSkill;

trait HasSkills
{
    /** Skills this user owns — see AssistantSkill::forContext() for who a skill actually applies to. */
    public function skills(): HasMany
    {
        return $this->hasMany(AssistantSkill::class, 'owner_user_id');
    }
}
