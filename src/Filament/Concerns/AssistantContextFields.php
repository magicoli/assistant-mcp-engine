<?php

namespace Magicoli\AssistantMcpEngine\Filament\Concerns;

use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Magicoli\AssistantMcpEngine\Support\TimezoneOptions;

/**
 * Two independent fields for what the assistant should know beyond its tools: a timezone (see
 * settings('timezone')) and free-text notes (options.ai.notes, not cascaded: an assistant's and a
 * user's notes both surface, see InstructionsBuilder). A static factory, like AiProviderModelFields.
 */
class AssistantContextFields
{
    /**
     * $inheritsFrom names the level a blank value falls through to ('user' for a tenant-level field,
     * 'app' for a user-level one), so the placeholder shows that level's current timezone. Omit it for
     * the app-wide field.
     */
    public static function timezone(string $field, ?string $inheritsFrom = null): Select
    {
        return Select::make($field)
            ->label(__('common.timezone'))
            ->placeholder(self::placeholder($inheritsFrom))
            ->options(TimezoneOptions::options())
            ->searchable()
            ->native(false);
    }

    private static function placeholder(?string $inheritsFrom): ?Closure
    {
        return match ($inheritsFrom) {
            'user' => fn (): string => self::withResolvedValue(__('common.user_default'), self::inherited('user')),
            'app' => fn (): string => self::withResolvedValue(__('common.app_default'), self::inherited('app')),
            default => null,
        };
    }

    /** Same cascade as AiProviderModelFields::inherited() — see its own docblock. */
    private static function inherited(string $level): ?string
    {
        $settingsClass = config('assistant-mcp-engine.general_settings_class', 'App\\Settings\\GeneralSettings');

        $timezone = match ($level) {
            'user' => auth()->user()?->option('timezone')
                ?? data_get(app($settingsClass), 'timezone')
                ?? config('app.timezone'),
            'app' => data_get(app($settingsClass), 'timezone')
                ?? config('app.timezone'),
        };

        return filled($timezone) ? (TimezoneOptions::options()[$timezone] ?? $timezone) : null;
    }

    private static function withResolvedValue(string $label, ?string $value): string
    {
        return filled($value) ? "{$label} ({$value})" : $label;
    }

    public static function notes(string $field): Textarea
    {
        return Textarea::make($field)
            ->label(__('assistants.notes'))
            ->helperText(__('assistants.notes_helper'))
            ->rows(3);
    }

    /**
     * The assistant's own text, stored in options.ai.notes like a user's notes: who it is, its role in
     * words, its home and places, the people it works for, how it talks. Read at every conversation.
     */
    public static function about(string $field): Textarea
    {
        return Textarea::make($field)
            ->label(__('assistants.about'))
            ->helperText(__('assistants.about_helper'))
            ->rows(10)
            ->autosize();
    }

    /** The assistant's own gender, for the few fixed lines that agree with it (« Désolée »). */
    public static function gender(string $field): Select
    {
        return Select::make($field)
            ->label(__('assistants.gender'))
            ->options([
                'female' => __('users.gender_female'),
                'male' => __('users.gender_male'),
                'other' => __('users.gender_other'),
            ])
            ->placeholder(__('users.gender_placeholder'))
            ->dehydrated(fn (?string $state): bool => filled($state));
    }

    /**
     * What the assistant knows and says when visitors talk to it in-world (anyone but its handler): read
     * only for their messages, with nothing else of its owner's.
     */
    public static function visitorNotes(string $field): Textarea
    {
        return Textarea::make($field)
            ->label(__('assistants.visitor_notes'))
            ->helperText(__('assistants.visitor_notes_helper'))
            ->rows(5)
            ->autosize()
            // Blank: no key, as before the field existed.
            ->dehydrated(fn (?string $state): bool => filled($state));
    }

    /**
     * Owner-editable slug. The app's URLs and the MCP path (/mcp/{slug}/...) read $assistant->slug on
     * every request; EditAssistantProfile redirects to the new URL after a change (see its
     * getRedirectUrl()).
     */
    public static function slug(): TextInput
    {
        return TextInput::make('slug')
            ->label(__('assistants.slug'))
            ->helperText(__('assistants.slug_helper'))
            ->required()
            ->maxLength(255)
            ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
            ->unique(table: 'assistants', ignoreRecord: true);
    }
}
