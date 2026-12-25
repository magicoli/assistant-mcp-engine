<?php

namespace Magicoli\AssistantMcpEngine\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Database\Factories\AssistantRoleFactory;

/**
 * What an assistant does (builder, community manager, personal assistant...): the skills it uses and
 * the MCP tools it gets. Owned by a user, who gives it to assistants; an assistant has one or more.
 */
class AssistantRole extends Model
{
    /** @use HasFactory<AssistantRoleFactory> */
    use HasFactory;

    protected $fillable = ['owner_user_id', 'name', 'slug', 'description'];

    protected static function newFactory(): AssistantRoleFactory
    {
        return AssistantRoleFactory::new();
    }

    /** config('auth.providers.users.model'): the engine doesn't own the app's own User model. */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(config('auth.providers.users.model'), 'owner_user_id');
    }

    /** User-owned skills; an assistant-owned skill belongs to its assistant, never to a role. */
    public function skills(): BelongsToMany
    {
        return $this->belongsToMany(AssistantSkill::class)->withTimestamps();
    }

    public function tools(): BelongsToMany
    {
        return $this->belongsToMany(McpTool::class)->withTimestamps();
    }

    public function assistants(): BelongsToMany
    {
        return $this->belongsToMany(Assistant::class)->withTimestamps();
    }

    public function canBeEditedBy(AssistantUser $user): bool
    {
        return $this->owner_user_id === $user->getAuthIdentifier();
    }
}
