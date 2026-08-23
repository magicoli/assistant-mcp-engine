<?php

namespace Magicoli\AssistantMcpEngine\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Database\Factories\AssistantSkillFactory;

/**
 * Belongs to exactly one of a User or an Assistant, never both, never neither — see
 * booted() below. A user-owned skill only ever applies when that specific user is the
 * one in the conversation (optionally narrowed to one of their own assistants via
 * `assistant`); an assistant-owned skill applies to every member of that assistant,
 * whoever's chatting. See forContext() for the actual visibility rule both collapse
 * into, and canBeEditedBy() for who's allowed to change one.
 */
class AssistantSkill extends Model
{
    /** @use HasFactory<AssistantSkillFactory> */
    use HasFactory;

    /** The standard property, not #[Fillable(...)] - see Assistant's own docblock note on why. */
    protected $fillable = ['owner_user_id', 'owner_assistant_id', 'assistant_id', 'name', 'slug', 'description', 'content', 'is_active'];

    protected static function newFactory(): AssistantSkillFactory
    {
        return AssistantSkillFactory::new();
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (AssistantSkill $skill): void {
            throw_if(
                filled($skill->owner_user_id) === filled($skill->owner_assistant_id),
                new InvalidArgumentException('An AssistantSkill must have exactly one of owner_user_id or owner_assistant_id set.')
            );

            throw_if(
                static::duplicateSlugQuery($skill)->exists(),
                new InvalidArgumentException("A skill with slug \"{$skill->slug}\" already exists for this owner.")
            );
        });
    }

    /**
     * Not a DB-level unique() — see the migration's own comment: a composite index over
     * two columns where exactly one is always NULL can't enforce this (NULL never equals
     * NULL to a unique index), so it's done here instead, with whereNull()/where()
     * chosen per column so an actual NULL correctly matches another NULL.
     */
    private static function duplicateSlugQuery(AssistantSkill $skill): Builder
    {
        return static::query()
            ->where('slug', $skill->slug)
            ->where(fn (Builder $q) => $skill->owner_user_id === null ? $q->whereNull('owner_user_id') : $q->where('owner_user_id', $skill->owner_user_id))
            ->where(fn (Builder $q) => $skill->owner_assistant_id === null ? $q->whereNull('owner_assistant_id') : $q->where('owner_assistant_id', $skill->owner_assistant_id))
            ->when($skill->exists, fn (Builder $q) => $q->whereKeyNot($skill->getKey()));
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

    /** Scope restriction for a user-owned skill only — see the migration's own comment. */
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
     * Skills that actually apply to this exact user+assistant conversation. Assumes
     * $user is already a verified member of $assistant — both existing callers
     * (PersonalAssistantServer::boot() and the App-panel Filament context) only ever
     * reach here after that's already been checked elsewhere; a new caller must check
     * it itself before relying on this.
     *
     * @return Collection<int, AssistantSkill>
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
