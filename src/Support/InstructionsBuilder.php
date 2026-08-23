<?php

namespace Magicoli\AssistantMcpEngine\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Locale;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantMemory;
use Magicoli\AssistantMcpEngine\Models\AssistantSkill;

/**
 * The one place the assistant's system prompt is assembled — from config/prompts.php's template
 * strings and, when available, the current assistant/user's own identity and notes.
 *
 * Both gateways call this: PersonalAssistantServer (MCP, no assistant/user — no auth/tenant
 * there yet) and PersonalAssistant::instructions() (chat, both available from the request).
 */
class InstructionsBuilder
{
    public static function build(?Assistant $assistant = null, ?AssistantUser $user = null): string
    {
        $parts = array_filter([
            self::identity($assistant, $user),
            config('prompts.tool_discipline'),
            self::notes($assistant, $user),
            self::skills($assistant, $user),
            self::memories($assistant, $user),
        ], fn (string $part): bool => filled($part));

        return implode("\n\n", $parts);
    }

    private static function identity(?Assistant $assistant, ?AssistantUser $user): string
    {
        $timezone = settings('timezone', config('app.timezone'));

        $identity = strtr(config('prompts.identity'), [
            ':assistant_name' => $assistant?->name ?: config('app.name'),
            ':user_sentence' => $user
                ? strtr(config('prompts.talking_with'), [':user_name' => $user->name]).self::genderHint($user)
                : '',
            ':language' => Str::ucfirst(Locale::getDisplayLanguage(app()->getLocale(), app()->getLocale())),
            ':datetime' => now()->setTimezone($timezone)->toDayDateTimeString()." ({$timezone})",
        ]);

        // No $user means no auth/tenant context at all — the MCP case, never the in-app chat
        // (always signed in). The connecting client may know the real answer even when we don't.
        if (! $user) {
            $identity .= ' '.config('prompts.context_request');
        }

        return $identity;
    }

    /**
     * Blank or 'other' both mean stay neutral, not "unknown, guess anyway" — only an explicit
     * male/female answer gets a hint at all. See config('prompts.gender_hint')'s own comment.
     */
    private static function genderHint(AssistantUser $user): string
    {
        $label = match ($user->option('gender')) {
            'male' => 'a man',
            'female' => 'a woman',
            default => null,
        };

        if (! $label) {
            return '';
        }

        return strtr(config('prompts.gender_hint'), [':user_name' => $user->name, ':gender' => $label]);
    }

    private static function notes(?Assistant $assistant, ?AssistantUser $user): string
    {
        $notes = collect([$assistant?->option('ai.notes'), $user?->option('ai.notes')])
            ->filter(fn (?string $note): bool => filled($note))
            ->map(fn (string $note): string => "- {$note}");

        if ($notes->isEmpty()) {
            return '';
        }

        return config('prompts.notes_intro')."\n".$notes->implode("\n");
    }

    /**
     * Tier 1 of AssistantSkill's own "progressive disclosure" — each skill's short description,
     * always present here so the model knows WHEN one is relevant without a round trip;
     * the full content (tier 2) is only fetched via the get_skill tool once it actually
     * is. $user is nullable here (build(null, null) is a real path — MCP with no route
     * context) even though AssistantSkill::forContext() itself requires one.
     */
    private static function skills(?Assistant $assistant, ?AssistantUser $user): string
    {
        if (! $user) {
            return '';
        }

        $skills = AssistantSkill::forContext($user, $assistant);

        if ($skills->isEmpty()) {
            return '';
        }

        return config('prompts.skills_intro')."\n"
            .$skills->map(fn (AssistantSkill $skill): string => "- **{$skill->name}** (id {$skill->id}): {$skill->description}")->implode("\n");
    }

    /**
     * Same tier-1 progressive-disclosure shape as skills() above, but grouped by
     * category — AssistantMemory is what the assistant learns and saves on its own initiative
     * (see AssistantMemory's own docblock for the full distinction from AssistantSkill), and
     * grouping by category makes it easier for the model to scan the categories that
     * relate to whatever's actually being discussed right now, rather than a flat list.
     *
     * Unlike skills() above, this returns something even with zero memories: the
     * "watch for cues" line has to be there from the very first turn — the first time
     * someone says "remember this" there's nothing in the list yet to imply it.
     */
    private static function memories(?Assistant $assistant, ?AssistantUser $user): string
    {
        if (! $user) {
            return '';
        }

        $watch = config('prompts.memories_watch');

        $memories = AssistantMemory::forContext($user, $assistant);

        if ($memories->isEmpty()) {
            return $watch;
        }

        $body = $memories->groupBy('category')->map(
            fn (Collection $group, string $category): string => "- {$category}:\n".$group
                ->map(fn (AssistantMemory $memory): string => "  - **{$memory->name}** (id {$memory->id}): {$memory->description}")
                ->implode("\n")
        )->implode("\n");

        return $watch."\n\n".config('prompts.memories_intro')."\n".$body;
    }
}
