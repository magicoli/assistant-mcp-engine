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
 * when that user is in the conversation, in the assistants with a role that has it (see
 * Assistant::roles()); an assistant-owned skill applies to every member. See forContext() for the
 * visibility rule and canBeEditedBy() for who may change one.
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
                $skill->roles()->detach();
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

    /** The roles that have this user-owned skill. Always empty on an assistant-owned skill. */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(AssistantRole::class)->withTimestamps();
    }

    /**
     * The assistants a role gives this user-owned skill to.
     *
     * @return Collection<int, Assistant>
     */
    public function assistants(): Collection
    {
        return Assistant::query()
            ->whereHas('roles.skills', fn (Builder $query) => $query->whereKey($this->getKey()))
            ->orderBy('name')
            ->get();
    }

    /**
     * Whether this assistant uses the skill, the one-record side of forContext(). Whose conversation it
     * is stays up to the caller.
     */
    public function appliesTo(Assistant $assistant): bool
    {
        return $this->is_active
            && ($this->owner_assistant_id === $assistant->getKey()
                || $this->roles()->whereHas('assistants', fn (Builder $query) => $query->whereKey($assistant->getKey()))->exists());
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
     * beforehand, and a new caller must too. Without an assistant there is no list: all of the user's own
     * skills apply.
     *
     * @return Collection<int, AssistantSkill>
     */
    public static function forContext(AssistantUser $user, ?Assistant $assistant): Collection
    {
        return static::query()
            ->where('is_active', true)
            ->where(function (Builder $query) use ($user, $assistant) {
                $query->where(function (Builder $q) use ($user, $assistant) {
                    $q->where('owner_user_id', $user->getAuthIdentifier());

                    if ($assistant) {
                        $q->whereHas('roles.assistants', fn (Builder $q2) => $q2->whereKey($assistant->getKey()));
                    }
                });

                if ($assistant) {
                    $query->orWhere('owner_assistant_id', $assistant->getKey());
                }
            })
            ->get();
    }
}
