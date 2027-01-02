<?php

namespace Magicoli\AssistantMcpEngine\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Magicoli\AssistantMcpEngine\Jobs\ErasePerson;
use Magicoli\AssistantMcpEngine\Jobs\SyncGrid;

/**
 * A grid that keeps its own do-not-follow list (the API of the OpenSim engine that runs it, "Do not follow"):
 * the people who ask one of our assistants to forget or ignore them are passed on to it (TellGrid), and what it
 * says of the others is applied here (hear()), as a signed notice (GridNoticeController) or read from it
 * (sync()). Nothing heard from a grid is ever told back.
 */
class AssistantGrid extends Model
{
    protected $table = 'assistant_grids';

    protected $fillable = ['slug', 'login_uri', 'url', 'key', 'secret', 'last_event', 'last_event_at'];

    protected $hidden = ['key', 'secret'];

    protected function casts(): array
    {
        return ['key' => 'encrypted', 'secret' => 'encrypted', 'last_event' => 'integer', 'last_event_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        // Who a grid had on its list stays ignored without it. Not every database follows the keys between tables.
        static::deleting(fn (self $grid) => AssistantIgnoredPerson::query()->where('grid_id', $grid->getKey())->update(['grid_id' => null]));
    }

    /** The grid an avatar logs in to, if it is one of these. */
    public static function forLogin(?string $loginUri): ?self
    {
        $home = self::home((string) $loginUri);

        return $home === '' ? null : static::query()->get()->first(fn (self $grid): bool => self::home($grid->login_uri) === $home);
    }

    /** A grid's address as "host:port", or '' when it is not one. */
    public static function home(string $address): string
    {
        $parts = parse_url(Str::contains($address, '://') ? trim($address) : 'http://'.trim($address));

        return empty($parts['host']) ? '' : strtolower($parts['host']).':'.($parts['port'] ?? (($parts['scheme'] ?? '') === 'https' ? 443 : 80));
    }

    /** Requests to the API of this grid. */
    public function api(): PendingRequest
    {
        return Http::baseUrl(rtrim($this->url, '/').'/grids/'.rawurlencode($this->slug))
            ->withToken($this->key)->accept('application/vnd.api+json')->timeout(20)->connectTimeout(10);
    }

    /**
     * One notice, applied once: a copy of one already heard changes nothing.
     *
     * @param  array<string, mixed>  $data
     */
    public function notice(string $type, array $data, DateTimeInterface $at): void
    {
        $this->alone(function () use ($type, $data, $at): void {
            $event = (int) ($data['event'] ?? 0);

            // A lower number that is more recent: the grid's database started again.
            if ($this->last_event !== null && $event <= $this->last_event && $this->last_event_at?->gte($at)) {
                return;
            }

            $this->hear($type, $data, $at);
        });
    }

    /** Reads what was missed, or the whole list the first time and when some of it is gone. */
    public function sync(): void
    {
        $this->alone(function (): void {
            $whole = $this->last_event === null;
            $more = ! $whole;

            while ($more) {
                ['data' => $events, 'meta' => $meta] = $this->api()->get('do-not-follow/events', ['after' => $this->last_event])->throw()->json();
                $whole = $whole || ! $meta['complete'];
                // Lower than what we have: the grid's database started again, its events are read from the first.
                $restarted = $meta['event'] < $this->last_event;
                $more = $meta['more'] || $restarted;

                foreach ($events as ['attributes' => $event]) {
                    $this->hear($event['type'], $event, Carbon::parse($event['timestamp']));
                }

                $this->update(['last_event' => $restarted ? 0 : $meta['event']]);
            }

            if ($whole) {
                $this->readAll();
            }
        });
    }

    /** At most once an hour, on the queue. */
    public function syncLater(): void
    {
        if (Cache::add("assistant-grid-sync:{$this->getKey()}", true, now()->addHour())) {
            SyncGrid::dispatch($this->getKey());
        }
    }

    private function readAll(): void
    {
        $asked = now();
        $list = $this->api()->get('do-not-follow')->throw()->json();

        $people = collect($list['data'])->pluck('attributes')->each(fn (array $person) => AssistantIgnoredPerson::ignore(
            $person['avatar'], $this->inWorldName($person), $this->from($person), Carbon::createFromTimestamp((int) $person['since']),
        ))->pluck('avatar');

        // Who is not there any more; someone passed on to the grid while it was read is not in it yet.
        AssistantIgnoredPerson::query()->where('grid_id', $this->getKey())->where('updated_at', '<', $asked)->whereNotIn('person_id', $people)
            ->get()->each(fn (AssistantIgnoredPerson $person) => $person->delete());

        $this->update(['last_event' => (int) $list['meta']['event'], 'last_event_at' => $asked]);
    }

    /** @param  array<string, mixed>  $data */
    private function hear(string $type, array $data, DateTimeInterface $at): void
    {
        $id = strtolower((string) ($data['avatar'] ?? ''));

        if (Str::isUuid($id)) {
            match ($type) {
                'person.ignore' => AssistantIgnoredPerson::ignore($id, $this->inWorldName($data), $this->from($data), $at),
                'person.forget' => ErasePerson::dispatch($id, $this->inWorldName($data) ?: $this->knownName($id)),
                'person.listen' => AssistantIgnoredPerson::query()->where('person_id', $id)
                    ->where(fn ($query) => $query->whereNull('grid_id')->orWhere('grid_id', $this->getKey()))
                    // Who asked again since, here, stays ignored.
                    ->where(fn ($query) => $query->whereNull('asked_at')->orWhere('asked_at', '<=', $at))
                    ->get()->each(fn (AssistantIgnoredPerson $person) => $person->delete()),
                default => null,
            };
        }

        $this->update(['last_event' => (int) ($data['event'] ?? 0), 'last_event_at' => $at]);
    }

    /**
     * @param  array<string, mixed>  $person
     * @return array{grid_id: int, scope: string}
     */
    private function from(array $person): array
    {
        return ['grid_id' => $this->getKey(), 'scope' => Str::limit((string) ($person['scope'] ?? 'server'), 20, '')];
    }

    /**
     * Their name as our avatars see it: a visitor from another grid is "First.Last @grid:port".
     *
     * @param  array<string, mixed>  $person
     */
    private function inWorldName(array $person): string
    {
        $name = trim((string) ($person['name'] ?? ''));
        $home = (string) ($person['home'] ?? '');

        return $name === '' || $home === '' || self::home($home) === self::home($this->login_uri) ? $name : str_replace(' ', '.', $name).' @'.$home;
    }

    private function knownName(string $id): string
    {
        return AssistantIgnoredPerson::query()->where('person_id', $id)->value('name')
            ?? AssistantMemory::query()->where('person_id', $id)->value('name')
            ?? $id;
    }

    /** One at a time for a grid: its notices are in order. */
    private function alone(callable $do): void
    {
        Cache::lock("assistant-grid:{$this->getKey()}", 60)->block(15, function () use ($do): void {
            $this->refresh();
            $do();
        });
    }
}
