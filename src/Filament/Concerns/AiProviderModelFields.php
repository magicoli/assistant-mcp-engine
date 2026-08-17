<?php

namespace Magicoli\AssistantMcpEngine\Filament\Concerns;

use Closure;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Magicoli\AssistantMcpEngine\Support\AiModelCatalog;
use Magicoli\AssistantMcpEngine\Support\AiProviderOptions;

/**
 * The provider + model Select pair, identical everywhere it appears (an Assistant's own admin
 * CRUD form, a User's own admin CRUD form, a User's own preference form) except for which field
 * names back them. A static factory rather than a trait: those surfaces share no base class — a
 * plain static schema-builder class with no $this (AssistantForm, UserForm), a Livewire
 * component — so a method returning components is what actually fits all of them, not a mixin.
 *
 * $modelField remembers one model per provider, not a single value wiped on every switch: a
 * hidden {provider: model} map ($modelsMapField) is kept in sync as the model Select changes,
 * and read back when the provider Select changes, so returning to a provider restores what was
 * last chosen for it instead of an invalid or blank field. $modelField itself is still what
 * settings('ai.model') reads — always in sync with the map entry for whichever provider is
 * currently selected, so nothing downstream needs to know the map exists.
 */
class AiProviderModelFields
{
    /**
     * $providerHelperText varies per surface (what overriding this level actually means).
     * $inheritsFrom says which level a blank value falls through to next — 'user' for a
     * tenant-level field (an Assistant's own), 'app' for a user-level field — so the
     * placeholder can name that level's actual current value, not just "User default" with no
     * way to tell what that default currently is without saving and reopening. Omit it for the
     * app-wide field itself, which has nothing above it to preview.
     *
     * @return array{0: Select, 1: Select, 2: Hidden}
     */
    public static function make(
        string $providerField,
        string $modelField,
        string $modelsMapField,
        ?string $providerHelperText = null,
        ?string $inheritsFrom = null,
    ): array {
        return [
            Section::make()
                ->contained(false)
                ->columns(2)
                ->schema([
                    Select::make($providerField)
                        ->label(__('common.ai_provider'))
                        ->helperText($providerHelperText)
                        ->placeholder(self::placeholder($inheritsFrom))
                        ->options(AiProviderOptions::options())
                        ->native(false)
                        ->live()
                        ->afterStateUpdated(function (Get $get, Set $set, ?string $state) use ($modelField, $modelsMapField): void {
                            $set($modelField, filled($state) ? $get("{$modelsMapField}.{$state}") : null);
                        }),
                    Select::make($modelField)
                        ->label(__('common.model'))
                        ->options(fn (Get $get): array => filled($get($providerField))
                            ? AiModelCatalog::forProvider($get($providerField))
                            : [])
                        ->searchable()
                        ->native(false)
                        ->live()
                        ->disabled(fn (Get $get): bool => blank($get($providerField)))
                        ->afterStateUpdated(function (Get $get, Set $set, ?string $state) use ($providerField, $modelsMapField): void {
                            if (filled($provider = $get($providerField))) {
                                $set("{$modelsMapField}.{$provider}", $state);
                            }
                        }),
                ]),
            Hidden::make($modelsMapField)->default([]),
        ];
    }

    /**
     * A Closure, not a plain string: the resolved value can change between page loads (someone
     * else's setting, or the provider list itself), so it needs computing at render time, not
     * once when the schema is built.
     */
    private static function placeholder(?string $inheritsFrom): ?Closure
    {
        return match ($inheritsFrom) {
            'user' => fn (): string => self::withResolvedValue(__('common.user_default'), self::inherited('user')),
            'app' => fn (): string => self::withResolvedValue(__('common.app_default'), self::inherited('app')),
            default => null,
        };
    }

    /**
     * What a blank field at $inheritsFrom's level would actually resolve to — the same cascade
     * settings() itself walks, started one level below the field being edited: 'user' skips
     * straight to the signed-in user's own override (a tenant-level field's blank inherits from
     * the user, not from itself), 'app' skips the user level too (a user-level field's blank
     * inherits app-wide, not from another user).
     */
    private static function inherited(string $level): ?string
    {
        $settingsClass = config('assistant-mcp-engine.general_settings_class', 'App\\Settings\\GeneralSettings');

        $provider = match ($level) {
            'user' => auth()->user()?->option('ai.default')
                ?? data_get(app($settingsClass), 'ai.default')
                ?? config('ai.default'),
            'app' => data_get(app($settingsClass), 'ai.default')
                ?? config('ai.default'),
        };

        return filled($provider) ? (AiProviderOptions::options()[$provider] ?? $provider) : null;
    }

    private static function withResolvedValue(string $label, ?string $value): string
    {
        return filled($value) ? "{$label} ({$value})" : $label;
    }
}
