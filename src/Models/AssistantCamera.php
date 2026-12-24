<?php

namespace Magicoli\AssistantMcpEngine\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A viewer that belongs to no assistant's avatar: a camera avatar or a screen shared by several
 * assistants. Its viewer announces itself with its owner's token, good for this camera only.
 */
class AssistantCamera extends Model
{
    protected $fillable = ['owner_id', 'name', 'viewer', 'viewer_seen_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['viewer' => 'array', 'viewer_seen_at' => 'datetime'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(config('auth.providers.users.model'), 'owner_id');
    }

    /** The assistants that use this camera: their administrators see it. */
    public function assistants(): BelongsToMany
    {
        return $this->belongsToMany(Assistant::class)->withTimestamps();
    }

    /** The ability of the token its viewer announces itself with. */
    public function announceAbility(): string
    {
        return "camera:{$this->getKey()}";
    }

    public function acceptsAnnounce(mixed $user): bool
    {
        $token = $user?->currentAccessToken();

        return $token !== null
            && in_array($this->announceAbility(), (array) ($token->abilities ?? []), true)
            && $this->owner_id === $user->getAuthIdentifier();
    }
}
