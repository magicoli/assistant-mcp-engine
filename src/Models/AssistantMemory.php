<?php

namespace Magicoli\AssistantMcpEngine\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Database\Factories\AssistantMemoryFactory;

/**
 * A fact the assistant learns during a conversation and saves on its own initiative, unlike
 * AssistantSkill, the human-curated reference content (a separate resource, never merged with this
 * one). It belongs to exactly one of a User or an Assistant and, unlike a skill, always lives in
 * exactly one assistant: a user-owned memory names it in `assistant_id`, an assistant-owned one is its
 * own `owner_assistant_id`. Knowledge shared between assistants belongs in a skill.
 *
 * Every change keeps the previous state as an AssistantMemoryRevision, and assistants only edit one
 * line at a time (replaceText(), insertText()), so nothing they do can lose content for good.
 *
 * `category` groups a memory for display and for InstructionsBuilder::memories(): 'user' (facts about
 * the person), 'topics' (general subjects, the default), 'projects' (zones, business contexts) or
 * 'people' (named individuals). A plain string, not a DB enum, and independent of visibility:
 * forContext() never filters by it.
 *
 * A memory with a `person_id` (an avatar id) holds what that person said themselves in-world: it is the only
 * kind shown while a visitor talks, and only to the person it is about, so nothing else may be written in it.
 */
class AssistantMemory extends Model
{
    /** @use HasFactory<AssistantMemoryFactory> */
    use HasFactory;

    /** Lines kept about one person: past that, the oldest go (the revisions keep them). */
    public const PERSON_LINES = 40;

    public const PERSON_NOTE_LENGTH = 300;

    protected $fillable = ['owner_user_id', 'owner_assistant_id', 'assistant_id', 'category', 'person_id', 'name', 'slug', 'description', 'content', 'is_active'];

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
                filled($memory->owner_user_id) !== filled($memory->assistant_id),
                new InvalidArgumentException('An AssistantMemory must belong to exactly one assistant: assistant_id is required for a user-owned memory, and only for one.')
            );

            throw_if(
                static::duplicateSlugQuery($memory)->exists(),
                new InvalidArgumentException("A memory with slug \"{$memory->slug}\" already exists in this assistant.")
            );
        });

        static::updating(function (AssistantMemory $memory): void {
            if ($memory->isDirty(AssistantMemoryRevision::TRACKED)) {
                $memory->revisions()->create([
                    ...collect(AssistantMemoryRevision::TRACKED)->mapWithKeys(fn (string $field): array => [$field => $memory->getOriginal($field)])->all(),
                    'user_id' => auth()->id(),
                ]);
            }
        });
    }

    /**
     * No DB-level unique(): which columns apply depends on the kind of owner. A slug is unique within the
     * list one assistant shows one user.
     */
    private static function duplicateSlugQuery(AssistantMemory $memory): Builder
    {
        $assistantId = $memory->owner_assistant_id ?? $memory->assistant_id;

        return static::query()
            ->where('slug', $memory->slug)
            ->where(fn (Builder $q) => $q
                ->where('owner_assistant_id', $assistantId)
                ->orWhere(fn (Builder $q) => $q
                    ->where('owner_user_id', $memory->owner_user_id)
                    ->where('assistant_id', $assistantId)))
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

    /** The assistant a user-owned memory lives in; null on an assistant-owned one. */
    public function assistant(): BelongsTo
    {
        return $this->belongsTo(Assistant::class, 'assistant_id');
    }

    /** @return HasMany<AssistantMemoryRevision, $this> */
    public function revisions(): HasMany
    {
        return $this->hasMany(AssistantMemoryRevision::class)->latest('id');
    }

    /**
     * Replaces the one occurrence of $old, which must stay within a single line, so one call can never
     * wipe more than a line. An empty $new matching a whole line removes that line.
     *
     * @throws InvalidArgumentException with a message meant for the calling model
     */
    public function replaceText(string $old, string $new): void
    {
        throw_if(blank($old), new InvalidArgumentException('old_str is empty.'));
        throw_if(str_contains($old, "\n"), new InvalidArgumentException('old_str spans several lines: change one line at a time.'));

        $count = substr_count($this->content, $old);

        throw_if($count === 0, new InvalidArgumentException('old_str was not found: call get_memory and copy the text exactly as it is.'));
        throw_if($count > 1, new InvalidArgumentException("old_str appears {$count} times: include more of its line so it appears only once."));

        $lines = explode("\n", $this->content);
        $wholeLine = array_search($old, $lines, true);

        if ($new === '' && $wholeLine !== false) {
            unset($lines[$wholeLine]);
            $this->content = implode("\n", $lines);

            return;
        }

        $this->content = str_replace($old, $new, $this->content);
    }

    /**
     * Inserts $text as new lines after line $after (0 = at the top), at the end when null.
     *
     * @throws InvalidArgumentException with a message meant for the calling model
     */
    public function insertText(string $text, ?int $after = null): void
    {
        $text = trim($text, "\r\n");

        throw_if(blank($text), new InvalidArgumentException('insert_text is empty.'));

        $lines = filled($this->content) ? explode("\n", rtrim($this->content, "\r\n")) : [];
        $after ??= count($lines);

        throw_if($after < 0 || $after > count($lines), new InvalidArgumentException('insert_line must be between 0 and '.count($lines).'.'));
        throw_if(in_array($text, $lines, true), new InvalidArgumentException('This line is already in the memory.'));

        array_splice($lines, $after, 0, explode("\n", $text));
        $this->content = implode("\n", $lines);
    }

    /** What $assistant keeps of the person with this avatar id, null when nothing is (or when it was turned off). */
    public static function aboutPerson(Assistant $assistant, string $personId): ?self
    {
        return static::query()
            ->where('assistant_id', $assistant->getKey())
            ->where('owner_user_id', $assistant->owner_id)
            ->where('person_id', strtolower($personId))
            ->where('is_active', true)
            ->first();
    }

    /**
     * Adds a dated line to what $assistant keeps of this person; the memory is created with its first line.
     * Null when its owner turned it off: nothing more is kept of this person.
     */
    public static function rememberPerson(Assistant $assistant, string $personId, string $name, string $note): ?self
    {
        $personId = strtolower($personId);
        $memory = static::query()->firstOrNew([
            'assistant_id' => $assistant->getKey(),
            'owner_user_id' => $assistant->owner_id,
            'person_id' => $personId,
        ], [
            'category' => 'people',
            'slug' => "person-{$personId}",
            'description' => 'Met in-world: what they told you themselves.',
            'is_active' => true,
        ]);

        if (! $memory->is_active) {
            return null;
        }

        $line = '- '.now()->toDateString().': '.Str::squish($note);
        $lines = filled($memory->content) ? explode("\n", $memory->content) : [];

        if (! in_array($line, $lines, true)) {
            $memory->fill(['name' => $name, 'content' => implode("\n", array_slice([...$lines, $line], -self::PERSON_LINES))])->save();
        }

        return $memory;
    }

    public function canBeEditedBy(AssistantUser $user): bool
    {
        if ($this->owner_user_id !== null) {
            return $this->owner_user_id === $user->getAuthIdentifier();
        }

        return $this->ownerAssistant?->isAdministeredBy($user) ?? false;
    }

    /**
     * Memories that apply to this user+assistant conversation: the assistant's own, and the user's in that
     * assistant. None without an assistant. Assumes $user is a verified member of $assistant (see
     * AssistantSkill::forContext()). Not filtered by category, which belongs to the presentation layer.
     *
     * @return Collection<int, AssistantMemory>
     */
    public static function forContext(AssistantUser $user, ?Assistant $assistant): Collection
    {
        if (! $assistant) {
            return new Collection;
        }

        return static::query()
            ->where('is_active', true)
            ->where(fn (Builder $query) => $query
                ->where('owner_assistant_id', $assistant->getKey())
                ->orWhere(fn (Builder $q) => $q
                    ->where('owner_user_id', $user->getAuthIdentifier())
                    ->where('assistant_id', $assistant->getKey())))
            ->get();
    }
}
