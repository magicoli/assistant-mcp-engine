<?php

namespace Magicoli\AssistantMcpEngine\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A memory as it was just before one change, kept so any change can be undone. Written by
 * AssistantMemory itself on every update (see AssistantMemory::booted()), never by hand.
 */
class AssistantMemoryRevision extends Model
{
    /** The memory fields a revision keeps, and restores. */
    public const array TRACKED = ['category', 'name', 'description', 'content', 'is_active'];

    protected $fillable = ['assistant_memory_id', 'user_id', 'category', 'name', 'description', 'content', 'is_active'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'content' => 'encrypted',
        ];
    }

    public function memory(): BelongsTo
    {
        return $this->belongsTo(AssistantMemory::class, 'assistant_memory_id');
    }

    /** config('auth.providers.users.model'): the engine doesn't own the app's own User model. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(config('auth.providers.users.model'), 'user_id');
    }

    /** Puts the memory back as it was in this revision; the replaced state becomes a revision itself. */
    public function restore(): void
    {
        $this->memory->update($this->only(self::TRACKED));
    }
}
