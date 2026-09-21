<?php

namespace Magicoli\AssistantMcpEngine\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * The models a provider offers right now, fetched from its own API (laravel/ai has no such list). One
 * class with a fetcher per provider rather than an interface and a registry: there is one config
 * instance per driver.
 */
class AiModelCatalog
{
    /**
     * @return array<string, string> model id => label
     */
    public static function forProvider(string $provider): array
    {
        return Cache::remember(
            "ai-model-catalog.{$provider}",
            now()->addMinutes(30),
            fn (): array => self::fetch($provider),
        );
    }

    /**
     * @return array<string, string>
     */
    private static function fetch(string $provider): array
    {
        try {
            return match ($provider) {
                'anthropic' => self::fromAnthropic(),
                'openrouter' => self::fromOpenRouter(),
                'mistral' => self::fromMistral(),
                'openai' => self::fromOpenAi(),
                'ollama' => self::fromOllama(),
                default => [],
            };
        } catch (Throwable) {
            // A transient outage or a bad key degrades the Select to "no options", not a 500 —
            // cached like a real answer too, briefly, so a keystroke storm can't hammer a
            // provider that's already failing.
            return [];
        }
    }

    private static function fromAnthropic(): array
    {
        $config = config('ai.providers.anthropic', []);

        $models = Http::withHeaders([
            'x-api-key' => $config['key'] ?? '',
            'anthropic-version' => '2023-06-01',
        ])->get(rtrim($config['url'] ?? 'https://api.anthropic.com/v1', '/').'/models')
            ->throw()->json('data', []);

        return collect($models)->mapWithKeys(
            fn (array $model): array => [$model['id'] => $model['display_name'] ?? $model['id']],
        )->all();
    }

    private static function fromMistral(): array
    {
        $config = config('ai.providers.mistral', []);

        $models = Http::withToken($config['key'] ?? '')
            ->get(rtrim($config['url'] ?? 'https://api.mistral.ai/v1', '/').'/models')
            ->throw()->json('data', []);

        return collect($models)->mapWithKeys(
            fn (array $model): array => [$model['id'] => $model['name'] ?? $model['id']],
        )->all();
    }

    private static function fromOpenAi(): array
    {
        $config = config('ai.providers.openai', []);

        $models = Http::withToken($config['key'] ?? '')
            ->get(rtrim($config['url'] ?? 'https://api.openai.com/v1', '/').'/models')
            ->throw()->json('data', []);

        // OpenAI's list mixes whisper, embedding, tts and dall-e ids with chat models, with no capability
        // field to filter on: a slightly noisy list beats a name filter that could hide the right model.
        return collect($models)->mapWithKeys(
            fn (array $model): array => [$model['id'] => $model['id']],
        )->all();
    }

    private static function fromOpenRouter(): array
    {
        $config = config('ai.providers.openrouter', []);

        $models = Http::withToken($config['key'] ?? '')
            ->get('https://openrouter.ai/api/v1/models')
            ->throw()->json('data', []);

        return collect($models)
            ->filter(fn (array $model): bool => in_array(
                'text',
                data_get($model, 'architecture.output_modalities', []),
                true,
            ))
            ->mapWithKeys(fn (array $model): array => [$model['id'] => $model['name'] ?? $model['id']])
            ->all();
    }

    private static function fromOllama(): array
    {
        $config = config('ai.providers.ollama', []);

        $models = Http::get(rtrim($config['url'] ?? 'http://localhost:11434', '/').'/api/tags')
            ->throw()->json('models', []);

        return collect($models)->mapWithKeys(
            fn (array $model): array => [$model['name'] => Str::before($model['name'], ':')],
        )->all();
    }
}
