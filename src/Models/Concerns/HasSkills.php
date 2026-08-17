<?php

namespace Magicoli\AssistantMcpEngine\Models\Concerns;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Magicoli\AssistantMcpEngine\Models\Skill;

trait HasSkills
{
    /** Skills this user owns — see Skill::forContext() for who a skill actually applies to. */
    public function skills(): HasMany
    {
        return $this->hasMany(Skill::class, 'owner_user_id');
    }
}
