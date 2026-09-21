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
 * The provider + model Select pair, identical everywhere it appears except for the field names that
 * back it. A static factory rather than a trait, since those surfaces share no base class.
 *
 * The model is remembered per provider: a hidden {provider: model} map ($modelsMapField) follows the
 * model Select and is read back when the provider changes, so returning to a provider restores its
 * last model. $modelField itself stays what settings('ai.model') reads.
 */
class AiProviderModelFields
{
    /**
     * $providerHelperText says what overriding this level means. $inheritsFrom names the level a blank
     * value falls through to ('user' for a tenant-level field, 'app' for a user-level one), so the
     * placeholder shows that level's current value; omit it for the app-wide field, which has nothing
     * above it.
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
     * What a blank field at $inheritsFrom's level resolves to: the settings() cascade started one level
     * below the edited field ('user' skips to the signed-in user's override, 'app' skips the user level
     * too).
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
