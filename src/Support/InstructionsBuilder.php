<?php

namespace Magicoli\AssistantMcpEngine\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Locale;
use Magicoli\AssistantMcpEngine\Ai\InWorld\InWorldMessage;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantTask;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;
use Magicoli\AssistantMcpEngine\Models\AssistantMemory;
use Magicoli\AssistantMcpEngine\Models\AssistantSkill;

/**
 * The one place the assistant's system prompt is assembled, from config/prompts.php's templates (the
 * engine's guardrails among them) and, when available, the current assistant's own text, the user's
 * notes, the skills of the assistant's roles and its memories. Used by
 * PersonalAssistantServer (MCP, no assistant/user context) and PersonalAssistant::instructions() (chat).
 */
class InstructionsBuilder
{
    /** How many of the people met in-world the memories' list names. */
    private const PEOPLE_LISTED = 30;

    public static function build(?Assistant $assistant = null, ?AssistantUser $user = null): string
    {
        $parts = array_filter([
            self::identity($assistant, $user),
            self::about($assistant),
            config('prompts.guardrails'),
            config('prompts.tool_discipline'),
            config('prompts.tool_record'),
            config('prompts.kept_texts'),
            (string) config('prompts.app'),
            config('prompts.untrusted_content').' '.config($assistant?->option('ai.web_open') ? 'prompts.web_open_rule' : 'prompts.web_fetch_rule'),
            self::webFetchDomains($assistant),
            self::notes($assistant, $user),
            self::skills($assistant, $user),
            self::avatars($assistant, $user),
            self::memories($assistant, $user),
        ], fn (string $part): bool => filled($part));

        return implode("\n\n", $parts);
    }

    /**
     * For a message an avatar received in-world: the same parts as build(), with an identity line that
     * does not name the owner as the speaker, then where the message came from and how to answer there.
     */
    public static function inWorld(InWorldMessage $message, ?Assistant $assistant, ?AssistantUser $user, ?string $summary = null): string
    {
        $section = strtr(config('prompts.in_world'), [
            ':avatar' => $message->avatar->label,
            ':owner' => $assistant?->owner?->name ?? $user?->name ?? '',
            ':channel_sentence' => config("prompts.in_world_channels.{$message->channel}", ''),
            ':announce_sentence' => config('prompts.in_world_announce.'.($message->announces ? 'text' : 'tool'), ''),
            ':owner_language' => self::ownerLanguage($assistant, $user),
        ]);

        if ($message->fromVisitor()) {
            return self::visitor($message, $assistant, $user, $section, $summary);
        }

        $parts = array_filter([
            strtr(config('prompts.in_world_identity'), [
                ':assistant_name' => $assistant?->name ?: config('app.name'),
                ':datetime' => self::now($assistant, $user),
            ]),
            self::about($assistant),
            config('prompts.guardrails'),
            config('prompts.tool_discipline'),
            config('prompts.tool_record'),
            config('prompts.kept_texts'),
            (string) config('prompts.app'),
            self::notes($assistant, $user),
            self::skills($assistant, $user),
            self::avatars($assistant, $user),
            self::team($assistant),
            self::memories($assistant, $user),
            config('prompts.in_world_memories'),
            self::person($message, $assistant),
            config('prompts.in_world_acting'),
            config('prompts.in_world_rules'),
            config('prompts.in_world_looking'),
            $section,
            filled($summary) ? config('prompts.in_world_summary_intro')."\n{$summary}" : '',
        ], fn (string $part): bool => filled($part));

        return implode("\n\n", $parts);
    }

    /**
     * For a visitor's message (anyone but the handler): who the assistant is and how it talks, its text for
     * visitors, what this very person told it before, the live grid's rules, where the message came from. Nothing
     * of its owner's: no notes about them, memories or skills.
     */
    private static function visitor(InWorldMessage $message, ?Assistant $assistant, ?AssistantUser $user, string $section, ?string $summary): string
    {
        $forVisitors = trim((string) $assistant?->option('ai.visitor_notes'));

        $parts = array_filter([
            strtr(config('prompts.in_world_identity'), [
                ':assistant_name' => $assistant?->name ?: config('app.name'),
                ':datetime' => self::now($assistant, $user),
            ]),
            self::about($assistant),
            config('prompts.guardrails'),
            config('prompts.tool_discipline'),
            config('prompts.in_world_visitor'),
            self::team($assistant),
            $forVisitors === '' ? '' : config('prompts.visitor_notes_intro')."\n".$forVisitors,
            self::person($message, $assistant),
            config('prompts.in_world_rules'),
            $section,
            filled($summary) ? config('prompts.in_world_summary_intro')."\n{$summary}" : '',
        ], fn (string $part): bool => filled($part));

        return implode("\n\n", $parts);
    }

    /** What the sender, when not the handler, told the assistant before, or that it knows nothing of them yet. */
    private static function person(InWorldMessage $message, ?Assistant $assistant): string
    {
        if (! $assistant || ! $message->aboutPerson()) {
            return '';
        }

        $memory = AssistantMemory::aboutPerson($assistant, $message->senderId);

        return config('prompts.in_world_person')."\n".($memory?->content ?: config('prompts.in_world_person_new'))
            .($memory && $message->channel !== 'im' ? "\n\n".config('prompts.in_world_person_public') : '');
    }

    /**
     * A background task (see RunAssistantTask): the assistant's identity, notes, skills, avatars and
     * memories as in-world, then the task's own frame: who asked, how to reach them, how to report.
     */
    /** The owner's instructions for the kind of work a task is (see Assistant::experts()). */
    private static function kind(AssistantTask $task, ?Assistant $assistant): string
    {
        $kind = $task->kind ? ($assistant?->experts()[$task->kind] ?? null) : null;

        return filled($kind['instructions'] ?? null)
            ? strtr(config('prompts.task_kind'), [':kind' => $kind['name'], ':instructions' => $kind['instructions']])
            : '';
    }

    public static function task(AssistantTask $task, ?Assistant $assistant, ?AssistantUser $user): string
    {
        $requester = $task->requester ?? [];
        $channel = $requester['channel'] ?? 'chat';

        $parts = array_filter([
            strtr(config('prompts.in_world_identity'), [
                ':assistant_name' => $assistant?->name ?: config('app.name'),
                ':datetime' => self::now($assistant, $user),
            ]),
            self::about($assistant),
            config('prompts.guardrails'),
            config('prompts.tool_discipline'),
            config('prompts.kept_texts'),
            (string) config('prompts.app'),
            config('prompts.untrusted_content').' '.config($assistant?->option('ai.web_open') ? 'prompts.web_open_rule' : 'prompts.web_fetch_rule'),
            self::notes($assistant, $user),
            self::skills($assistant, $user),
            self::avatars($assistant, $user),
            self::team($assistant),
            self::memories($assistant, $user),
            self::kind($task, $assistant),
            config('prompts.in_world_acting'),
            $task->avatar ? config('prompts.in_world_rules') : '',
            $task->avatar ? config('prompts.in_world_looking') : '',
            filled($requester['words'] ?? null) ? strtr(config('prompts.task_language'), [
                ':requester' => $requester['name'] ?? '',
                ':words' => $requester['words'],
                ':owner_language' => self::ownerLanguage($assistant, $user),
            ]) : '',
            strtr(config('prompts.task'), [
                ':requester' => $requester['name'] ?? ($user?->name ?? ''),
                ':contact_sentence' => strtr($task->answersByItself()
                    ? strtr(config('prompts.task_contact_followed'), [':how' => config("prompts.task_contact_how.{$channel}", '')])
                    : config("prompts.task_contact.{$channel}", config('prompts.task_contact.chat')), [
                    ':requester' => $requester['name'] ?? '',
                    ':requester_id' => $requester['id'] ?? '',
                ]),
            ]),
        ], fn (string $part): bool => filled($part));

        return implode("\n\n", $parts);
    }

    /**
     * In the timezone of the assistant, else of the user, else the app's: the date with the weekday
     * and the hour on 24 hours, with the zone and its UTC offset, so it reads one way only:
     * "Monday 14 December 2026, between 23:00 and 24:00 (America/Guadeloupe, UTC-4)".
     * Hour, not minute: the instructions stay the same through the hour, and so does their prompt cache.
     */
    /** The owner's language, in English, for the model: the language to use when a message shows none. */
    public static function ownerLanguage(?Assistant $assistant, ?AssistantUser $user = null): string
    {
        $locale = $assistant?->owner?->locale ?: $user?->locale ?: app()->getLocale();

        return Locale::getDisplayLanguage($locale, 'en') ?: $locale;
    }

    private static function now(?Assistant $assistant, ?AssistantUser $user): string
    {
        $timezone = settings('timezone', config('app.timezone'), $user, $assistant);
        $now = now()->setTimezone($timezone);
        $minutes = abs($now->utcOffset());
        $offset = ($now->utcOffset() < 0 ? '-' : '+').intdiv($minutes, 60).($minutes % 60 ? sprintf(':%02d', $minutes % 60) : '');

        return $now->format('l j F Y').sprintf(', between %02d:00 and %02d:00', $now->hour, $now->hour + 1)." ({$timezone}, UTC{$offset})";
    }

    private static function identity(?Assistant $assistant, ?AssistantUser $user): string
    {
        // The user's own language: MCP requests and queued chat turns run outside the panels,
        // where it would otherwise have been applied.
        $locale = $user?->locale ?: app()->getLocale();

        $identity = strtr(config('prompts.identity'), [
            ':assistant_name' => $assistant?->name ?: config('app.name'),
            ':user_sentence' => $user
                ? strtr(config('prompts.talking_with'), [':user_name' => $user->name]).self::genderHint($user)
                : '',
            ':language' => Str::ucfirst(Locale::getDisplayLanguage($locale, $locale)),
            ':datetime' => self::now($assistant, $user),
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

    private static function webFetchDomains(?Assistant $assistant): string
    {
        $domains = $assistant?->webFetchDomains() ?? [];

        return $domains === [] ? '' : strtr(config('prompts.web_fetch_domains'), [':domains' => implode(', ', $domains)]);
    }

    /**
     * Who the assistant is, as its owner describes it (identity, role in words, home, the people it works
     * for, how it talks, its places): the assistant's own text, whole, right after the identity line.
     */
    private static function about(?Assistant $assistant): string
    {
        $about = trim((string) $assistant?->option('ai.notes'));

        return implode("\n\n", array_filter([
            (string) config('prompts.own_gender.'.$assistant?->option('gender')),
            $about === '' ? '' : config('prompts.about_intro')."\n".$about,
        ]));
    }

    /**
     * The owner's other assistants, each with its avatars (name, grid), its roles and how to speak of it: so
     * an assistant knows every colleague it meets in-world, the day one is added. In a fixed order, for the
     * prompt cache.
     */
    private static function team(?Assistant $assistant): string
    {
        if (! $assistant?->owner_id) {
            return '';
        }

        $colleagues = Assistant::query()
            ->where('owner_id', $assistant->owner_id)
            ->whereKeyNot($assistant->getKey())
            ->with(['avatars' => fn ($query) => $query->orderBy('id'), 'roles' => fn ($query) => $query->orderBy('name')])
            ->orderBy('id')
            ->get()
            ->map(function (Assistant $colleague): string {
                $avatars = $colleague->avatars
                    ->map(fn ($avatar): string => trim("{$avatar->first_name} {$avatar->last_name}").' ('.(parse_url((string) $avatar->login_uri, PHP_URL_HOST) ?: $avatar->login_uri).')')
                    ->implode(', ');
                $pronoun = match ($colleague->option('gender')) {
                    'female' => 'she',
                    'male' => 'he',
                    default => null,
                };

                return "- {$colleague->name}"
                    .($avatars !== '' ? " — in-world: {$avatars}" : ' — no avatar in-world')
                    .($pronoun ? ", {$pronoun}" : '')
                    .($colleague->roles->isNotEmpty() ? '; roles: '.$colleague->roles->pluck('name')->implode(', ') : '');
            });

        return $colleagues->isEmpty() ? '' : strtr(config('prompts.team_intro'), [':owner' => $assistant->owner?->name ?? ''])."\n".$colleagues->implode("\n");
    }

    /** What the person told about themselves, for every assistant they talk with. */
    private static function notes(?Assistant $assistant, ?AssistantUser $user): string
    {
        $note = trim((string) $user?->option('ai.notes'));

        return $note === '' ? '' : config('prompts.notes_intro')."\n- {$note}";
    }

    /**
     * Tier 1 of AssistantSkill's progressive disclosure: each skill's short description, so the model
     * knows WHEN one is relevant; the full content is fetched with the get_skill tool. $user is nullable
     * (build(null, null) is a real path: MCP with no route context).
     */
    private static function skills(?Assistant $assistant, ?AssistantUser $user): string
    {
        if (! $user) {
            return '';
        }

        // In a fixed order: the instructions are cached as a prefix, byte for byte.
        $skills = AssistantSkill::forContext($user, $assistant)->sortBy('id')->values();

        if ($skills->isEmpty()) {
            return '';
        }

        return config('prompts.skills_intro')."\n"
            .$skills->map(fn (AssistantSkill $skill): string => "- **{$skill->name}** (id {$skill->id}): {$skill->description}")->implode("\n");
    }

    /**
     * The avatars whose tools PersonalAssistant offers (see AvatarTools), so the model knows which one a
     * tool drives. In-app only, like skills(): the MCP server does not offer avatar tools.
     */
    private static function avatars(?Assistant $assistant, ?AssistantUser $user): string
    {
        if (! $user || ! $assistant) {
            return '';
        }

        $avatars = $assistant->avatars()->where('enabled', true)->orderBy('id')->get();

        if ($avatars->isEmpty()) {
            return '';
        }

        $prefixed = $avatars->count() > 1;

        return config('prompts.avatars_intro')."\n"
            .$avatars->map(fn (AssistantAvatar $avatar): string => "- {$avatar->label}"
                .($prefixed ? " (prefix {$avatar->toolPrefix()})" : ''))->implode("\n");
    }

    /**
     * Tier-1 shape like skills(), grouped by category so the model can scan the ones relating to the
     * current topic (see AssistantMemory). Unlike skills(), it returns something even with no memory: the
     * "watch for cues" line must be there from the first turn.
     */
    private static function memories(?Assistant $assistant, ?AssistantUser $user): string
    {
        if (! $user) {
            return '';
        }

        $watch = config('prompts.memories_watch');

        // The people met in-world can be many: the latest ones are listed.
        [$people, $memories] = AssistantMemory::forContext($user, $assistant)->partition(fn (AssistantMemory $memory): bool => $memory->person_id !== null);
        $memories = $memories->concat($people->sortByDesc('updated_at')->take(self::PEOPLE_LISTED))->sortBy('id')->values();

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
