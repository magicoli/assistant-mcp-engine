<?php

namespace Magicoli\AssistantMcpEngine\Filament\Concerns;

use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Magicoli\AssistantMcpEngine\Support\TimezoneOptions;

/**
 * Two independent fields for what the assistant should know beyond its tools — a timezone
 * (see settings('timezone')) and free-text notes (options.ai.notes, not cascaded: an
 * assistant's and a user's notes both surface together, see InstructionsBuilder). Static
 * factory, same reasoning as AiProviderModelFields: the surfaces these appear on share no
 * base class.
 */
class AssistantContextFields
{
    /**
     * $inheritsFrom names which level a blank value falls through to — 'user' for a
     * tenant-level field, 'app' for a user-level field — so the placeholder can show that
     * level's actual current timezone, not just "User default" with no way to tell which
     * timezone that is without saving and reopening. Omit it for the app-wide field itself.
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
     * Owner-editable — was frozen at creation, auto-generated from the name, and never exposed
     * anywhere; the app's own URLs and the MCP path (/mcp/{slug}/...) read $assistant->slug
     * fresh on every request, so nothing else needs updating when this changes — but
     * EditAssistantProfile's own URL is keyed by the slug it's currently showing, so that page
     * redirects to the new one after a change; see its getRedirectUrl().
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
