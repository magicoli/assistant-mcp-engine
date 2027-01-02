<?php

namespace Magicoli\AssistantMcpEngine\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Magicoli\AssistantMcpEngine\Jobs\ShareIgnoredPeople;

/**
 * Someone met in-world who asked not to be listened to: every assistant ignores them, before any model. The
 * connectors drop what they say and leave them out of the people around (the list goes with their tools
 * answer, and at once through ShareIgnoredPeople). Only their name and avatar id are kept.
 *
 * A private message from them lifts it, after one warning written by the system (see privateMessage()).
 */
class AssistantIgnoredPerson extends Model
{
    /** A message this soon after the warning crossed it: it was not written knowingly. */
    public const WARNING_SECONDS = 3;

    /** Past this, the warning is given again. */
    public const WARNING_HOURS = 24;

    protected $table = 'assistant_ignored_people';

    protected $fillable = ['person_id', 'name', 'warned_at'];

    protected function casts(): array
    {
        return ['warned_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::created(fn () => ShareIgnoredPeople::dispatch());
        static::deleted(fn () => ShareIgnoredPeople::dispatch());
    }

    public static function ignore(string $personId, string $name): self
    {
        return static::query()->updateOrCreate(['person_id' => strtolower($personId)], ['name' => Str::limit($name, 100, ''), 'warned_at' => null]);
    }

    public static function ignores(?string $personId): bool
    {
        return filled($personId) && static::query()->where('person_id', strtolower($personId))->exists();
    }

    /** @return list<array{id: string, name: string}> the list as the connectors take it */
    public static function forConnectors(): array
    {
        return static::query()->orderBy('id')->get()->map(fn (self $person): array => ['id' => $person->person_id, 'name' => $person->name])->all();
    }

    /**
     * A private message from this person, which no model has read: the system's text to answer, '' to stay
     * silent, or null when they are listened to (never ignored, or this message lifts it).
     */
    public static function privateMessage(?string $personId, ?string $locale = null): ?string
    {
        $person = filled($personId) ? static::query()->where('person_id', strtolower($personId))->first() : null;

        if (! $person) {
            return null;
        }

        if ($person->warned_at === null || $person->warned_at->lt(now()->subHours(self::WARNING_HOURS))) {
            $person->update(['warned_at' => now()]);

            return __('avatars.in_world.ignored_warning', locale: $locale);
        }

        if ($person->warned_at->gt(now()->subSeconds(self::WARNING_SECONDS))) {
            return '';
        }

        $person->delete();

        return null;
    }
}
