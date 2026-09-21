<?php

namespace Magicoli\AssistantMcpEngine\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Database\Factories\AssistantMemoryFactory;

/**
 * A fact the assistant learns during a conversation and saves on its own initiative, unlike
 * AssistantSkill, the human-curated reference content (a separate resource, never merged with this
 * one). Ownership and visibility work as for AssistantSkill: it belongs to exactly one of a User or
 * an Assistant.
 *
 * `category` groups a memory for display and for InstructionsBuilder::memories(): 'user' (facts about
 * the person), 'topics' (general subjects, the default), 'projects' (zones, business contexts) or
 * 'people' (named individuals). A plain string, not a DB enum, and independent of visibility:
 * forContext() never filters by it.
 */
class AssistantMemory extends Model
{
    /** @use HasFactory<AssistantMemoryFactory> */
    use HasFactory;

    protected $fillable = ['owner_user_id', 'owner_assistant_id', 'assistant_id', 'category', 'name', 'slug', 'description', 'content', 'is_active'];

    protected static function newFactory(): AssistantMemoryFactory
    {
        return AssistantMemoryFactory::new();
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            // Protects against a DB dump/backup leak/casual SQL access — not against the
            // operator, who holds APP_KEY by construction. Same mechanism and same honest
            // limits as AssistantMailAccount's own imap_password/smtp_password. description stays
            // plain: it's the short summary the model scans every turn, and the one field
            // actually worth searching/browsing in the Filament table.
            'content' => 'encrypted',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (AssistantMemory $memory): void {
            throw_if(
                filled($memory->owner_user_id) === filled($memory->owner_assistant_id),
                new InvalidArgumentException('An AssistantMemory must have exactly one of owner_user_id or owner_assistant_id set.')
            );

            throw_if(
                static::duplicateSlugQuery($memory)->exists(),
                new InvalidArgumentException("A memory with slug \"{$memory->slug}\" already exists for this owner.")
            );
        });
    }

    /**
     * No DB-level unique(): a composite index over two columns where exactly one is always NULL cannot
     * enforce it, so it is checked here, with whereNull()/where() chosen per column.
     */
    private static function duplicateSlugQuery(AssistantMemory $memory): Builder
    {
        return static::query()
            ->where('slug', $memory->slug)
            ->where(fn (Builder $q) => $memory->owner_user_id === null ? $q->whereNull('owner_user_id') : $q->where('owner_user_id', $memory->owner_user_id))
            ->where(fn (Builder $q) => $memory->owner_assistant_id === null ? $q->whereNull('owner_assistant_id') : $q->where('owner_assistant_id', $memory->owner_assistant_id))
            ->when($memory->exists, fn (Builder $q) => $q->whereKeyNot($memory->getKey()));
    }

    /** config('auth.providers.users.model'): the engine doesn't own the app's own User model. */
    public function ownerUser(): BelongsTo
    {
        return $this->belongsTo(config('auth.providers.users.model'), 'owner_user_id');
    }

    public function ownerAssistant(): BelongsTo
    {
        return $this->belongsTo(Assistant::class, 'owner_assistant_id');
    }

    /** Scope restriction for a user-owned memory only — see the migration's own comment. */
    public function assistant(): BelongsTo
    {
        return $this->belongsTo(Assistant::class, 'assistant_id');
    }

    public function canBeEditedBy(AssistantUser $user): bool
    {
        if ($this->owner_user_id !== null) {
            return $this->owner_user_id === $user->getAuthIdentifier();
        }

        return $this->ownerAssistant?->isAdministeredBy($user) ?? false;
    }

    /**
     * Memories that apply to this user+assistant conversation. Assumes $user is a verified member of
     * $assistant (see AssistantSkill::forContext()). Not filtered by category, which belongs to the
     * presentation layer.
     *
     * @return Collection<int, AssistantMemory>
     */
    public static function forContext(AssistantUser $user, ?Assistant $assistant): Collection
    {
        return static::query()
            ->where('is_active', true)
            ->where(function (Builder $query) use ($user, $assistant) {
                $query->where(function (Builder $q) use ($user, $assistant) {
                    $q->where('owner_user_id', $user->getAuthIdentifier())
                        ->where(function (Builder $q2) use ($assistant) {
                            $q2->whereNull('assistant_id');

                            if ($assistant) {
                                $q2->orWhere('assistant_id', $assistant->getKey());
                            }
                        });
                });

                if ($assistant) {
                    $query->orWhere('owner_assistant_id', $assistant->getKey());
                }
            })
            ->get();
    }
}
