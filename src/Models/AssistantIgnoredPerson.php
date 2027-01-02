<?php

namespace Magicoli\AssistantMcpEngine\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Magicoli\AssistantMcpEngine\Jobs\ShareIgnoredPeople;

/**
 * Someone met in-world who asked not to be listened to: every assistant ignores them, before any model. The
 * connectors drop what they say and leave them out of the people around (the list goes with their tools
 * answer, and at once through ShareIgnoredPeople). Only their name and avatar id are kept.
 *
 * A private message from them to an assistant, after one warning written by the system (see privateMessage()),
 * lifts it for that assistant and the others of its owner; everyone else goes on ignoring them.
 *
 * `grid_id` is the grid that has them on its own list (see AssistantGrid), `asked_at` when they asked last, `scope`
 * how far they want it to go: kept and passed on, every assistant here ignores them whichever it is.
 */
class AssistantIgnoredPerson extends Model
{
    /** A message this soon after the warning crossed it: it was not written knowingly. */
    public const WARNING_SECONDS = 3;

    /** Past this, the warning is given again. */
    public const WARNING_HOURS = 24;

    /** How far what they ask goes: the app where they asked only, or every app of the server. */
    public const APP = 'app';

    public const SERVER = 'server';

    protected $table = 'assistant_ignored_people';

    protected $fillable = ['person_id', 'name', 'grid_id', 'scope', 'asked_at'];

    protected function casts(): array
    {
        return ['asked_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::created(fn () => ShareIgnoredPeople::dispatch());
        static::deleting(fn (self $person) => $person->owners()->delete());
        static::deleted(fn () => ShareIgnoredPeople::dispatch());
    }

    /** Where they stand with the owners whose assistants they wrote to. */
    public function owners(): HasMany
    {
        return $this->hasMany(AssistantIgnoredPersonOwner::class, 'ignored_person_id');
    }

    /**
     * Ignored by everyone from then on, the owners they had written to included.
     *
     * @param  array{grid_id?: int, scope?: string}  $from  the grid that says so, if one does
     * @param  ?DateTimeInterface  $at  when they asked (now by default): who they wrote to since keeps hearing them
     */
    public static function ignore(string $personId, string $name, array $from = [], ?DateTimeInterface $at = null): self
    {
        $at = Carbon::parse($at ?? now());
        $person = static::query()->firstOrNew(['person_id' => strtolower($personId)]);
        $person->fill([
            'name' => Str::limit(trim($name) ?: ($person->name ?: $person->person_id), 100, ''),
            'asked_at' => $person->asked_at?->gt($at) ? $person->asked_at : $at,
            ...$from,
        ])->save();

        $heard = $person->owners()->where('lifted_at', '<=', $at)->exists();
        $person->owners()->where(fn (Builder $query) => $query->whereNull('lifted_at')->orWhere('lifted_at', '<=', $at))->delete();

        if ($heard) {
            ShareIgnoredPeople::dispatch();
        }

        return $person;
    }

    /** The assistants of this owner do not listen to them. */
    public static function ignores(?string $personId, int $ownerId): bool
    {
        return filled($personId) && static::ignoredBy($ownerId)->where('person_id', strtolower($personId))->exists();
    }

    /** @return list<array{id: string, name: string}> the list as the connectors of this owner's avatars take it */
    public static function forConnectors(int $ownerId): array
    {
        return static::ignoredBy($ownerId)->orderBy('id')->get()->map(fn (self $person): array => ['id' => $person->person_id, 'name' => $person->name])->all();
    }

    /** @return Builder<self> */
    private static function ignoredBy(int $ownerId): Builder
    {
        return static::query()->whereDoesntHave('owners', fn (Builder $query) => $query->where('owner_id', $ownerId)->whereNotNull('lifted_at'));
    }

    /**
     * A private message from this person to an assistant of this owner, which no model has read: the system's
     * text to answer, '' to stay silent, or null when they are listened to (never ignored, or this message
     * lifts it).
     */
    public static function privateMessage(?string $personId, int $ownerId, ?string $locale = null): ?string
    {
        $person = filled($personId) ? static::ignoredBy($ownerId)->where('person_id', strtolower($personId))->first() : null;

        if (! $person) {
            return null;
        }

        $owner = $person->owners()->firstOrNew(['owner_id' => $ownerId]);

        if ($owner->warned_at === null || $owner->warned_at->lt(now()->subHours(self::WARNING_HOURS))) {
            $owner->fill(['warned_at' => now()])->save();

            return __('avatars.in_world.ignored_warning', locale: $locale);
        }

        if ($owner->warned_at->gt(now()->subSeconds(self::WARNING_SECONDS))) {
            return '';
        }

        $owner->update(['lifted_at' => now()]);
        ShareIgnoredPeople::dispatch();

        return null;
    }
}
