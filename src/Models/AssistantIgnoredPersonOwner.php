<?php

namespace Magicoli\AssistantMcpEngine\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Where an ignored person stands with the assistants of one owner: warned after a private message, then heard
 * again by them alone once `lifted_at` is set (see AssistantIgnoredPerson).
 */
class AssistantIgnoredPersonOwner extends Model
{
    protected $table = 'assistant_ignored_person_owners';

    protected $fillable = ['owner_id', 'warned_at', 'lifted_at'];

    protected function casts(): array
    {
        return ['warned_at' => 'datetime', 'lifted_at' => 'datetime'];
    }
}
