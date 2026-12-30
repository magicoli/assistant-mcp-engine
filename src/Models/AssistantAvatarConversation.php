<?php

namespace Magicoli\AssistantMcpEngine\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Magicoli\AssistantMcpEngine\Models\Concerns\KeepsWebFetchDomains;

/**
 * One in-world conversation of an avatar (local chat, an IM with someone, a group), keyed like the
 * connector keys it, pointing to the laravel/ai conversation that stores its messages.
 */
class AssistantAvatarConversation extends Model
{
    use KeepsWebFetchDomains;

    protected $fillable = ['assistant_avatar_id', 'key', 'conversation_id', 'summary', 'summarized_until', 'pending', 'web_fetch_domains', 'in_flight', 'turn_owner', 'turn_beat_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pending' => 'array',
            'in_flight' => 'array',
            'web_fetch_domains' => 'array',
            'turn_beat_at' => 'datetime',
        ];
    }

    public function avatar(): BelongsTo
    {
        return $this->belongsTo(AssistantAvatar::class, 'assistant_avatar_id');
    }

    public function turns(): HasMany
    {
        return $this->hasMany(AssistantInWorldTurn::class);
    }

    /**
     * Takes the conversation for a queued turn: when no turn holds it, or the one that does gave no sign of
     * life for 'in_world.queued.stale_after' seconds (its worker died). Atomic, so two workers never both get it.
     */
    public function claim(string $owner): bool
    {
        $stale = now()->subSeconds((int) config('assistant-mcp-engine.in_world.queued.stale_after', 600));

        return static::query()->whereKey($this->getKey())
            ->where(fn ($query) => $query->whereNull('turn_owner')->orWhere('turn_owner', $owner)
                ->orWhereNull('turn_beat_at')->orWhere('turn_beat_at', '<', $stale))
            ->update(['turn_owner' => $owner, 'turn_beat_at' => now()]) === 1;
    }

    /** A sign of life of the queued turn that holds the conversation. */
    public function beat(string $owner): void
    {
        static::query()->whereKey($this->getKey())->where('turn_owner', $owner)->update(['turn_beat_at' => now()]);
    }

    public function releaseClaim(string $owner): void
    {
        static::query()->whereKey($this->getKey())->where('turn_owner', $owner)->update(['turn_owner' => null, 'turn_beat_at' => null]);
    }

    /** A queued turn holds the conversation now and is alive. */
    public function claimed(): bool
    {
        $row = static::query()->whereKey($this->getKey())->first(['turn_owner', 'turn_beat_at']);
        $stale = now()->subSeconds((int) config('assistant-mcp-engine.in_world.queued.stale_after', 600));

        return $row?->turn_owner !== null && $row->turn_beat_at?->greaterThanOrEqualTo($stale);
    }
}
