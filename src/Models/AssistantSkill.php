<?php

namespace Magicoli\AssistantMcpEngine\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use InvalidArgumentException;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Database\Factories\AssistantSkillFactory;

/**
 * Belongs to exactly one of a User or an Assistant (see booted()). A user-owned skill applies only
 * when that user is in the conversation, in all of their assistants or only in those listed in
 * `assistants`; an assistant-owned skill applies to every member. See forContext() for the visibility
 * rule and canBeEditedBy() for who may change one.
 */
class AssistantSkill extends Model
{
    /** @use HasFactory<AssistantSkillFactory> */
    use HasFactory;

    protected $fillable = ['owner_user_id', 'owner_assistant_id', 'name', 'slug', 'description', 'content', 'is_active'];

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

        static::saved(function (AssistantSkill $skill): void {
            if ($skill->owner_assistant_id !== null) {
                $skill->assistants()->detach();
            }
        });
    }

    /**
     * No DB-level unique(): exactly one owner column is always NULL and NULL never equals NULL to a
     * unique index, so it is checked here, with whereNull()/where() chosen per column.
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

    /**
     * The assistants a user-owned skill is limited to; none means all of the user's assistants. Always
     * empty on an assistant-owned skill.
     */
    public function assistants(): BelongsToMany
    {
        return $this->belongsToMany(Assistant::class)->withTimestamps();
    }

    public function canBeEditedBy(AssistantUser $user): bool
    {
        if ($this->owner_user_id !== null) {
            return $this->owner_user_id === $user->getAuthIdentifier();
        }

        return $this->ownerAssistant?->isAdministeredBy($user) ?? false;
    }

    /**
     * Skills that apply to this user+assistant conversation. Assumes $user is already a verified member of
     * $assistant: both callers (PersonalAssistantServer::boot(), the App panel context) check it
     * beforehand, and a new caller must too.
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
                            $q2->whereDoesntHave('assistants');

                            if ($assistant) {
                                $q2->orWhereHas('assistants', fn (Builder $q3) => $q3->whereKey($assistant->getKey()));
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
