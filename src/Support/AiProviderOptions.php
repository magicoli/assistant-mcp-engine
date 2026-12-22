<?php

namespace Magicoli\AssistantMcpEngine\Support;

use Magicoli\AssistantMcpEngine\Models\Assistant;

/**
 * The providers of config('ai.providers') that can answer a chat prompt now: text-capable (cohere,
 * jina and voyageai are rerank/embedding only) and with a key in .env or an assistant's own key. It
 * reads config so it cannot drift from .env; the map below only gives display labels.
 */
class AiProviderOptions
{
    private const TEXT_CAPABLE_LABELS = [
        'anthropic' => 'Anthropic',
        'azure' => 'Azure OpenAI',
        'bedrock' => 'AWS Bedrock',
        'deepseek' => 'DeepSeek',
        'gemini' => 'Gemini',
        'groq' => 'Groq',
        'hetzner' => 'Hetzner',
        'mistral' => 'Mistral',
        'ollama' => 'Ollama',
        'openai' => 'OpenAI',
        'openai-compatible' => 'OpenAI-compatible',
        'openrouter' => 'OpenRouter',
        'xai' => 'xAI',
    ];

    /** @return array<int, string> provider keys, matching config('ai.providers') keys */
    public static function configured(): array
    {
        $ownKeys = Assistant::query()->whereNotNull('provider_keys')->get()
            ->flatMap(fn (Assistant $assistant): array => array_keys(array_filter($assistant->provider_keys ?? [])))
            ->all();

        return collect(config('ai.providers', []))
            ->only(array_keys(self::TEXT_CAPABLE_LABELS))
            ->filter(fn (array $provider, string $name): bool => filled($provider['key'] ?? null) || in_array($name, $ownKeys, true))
            ->keys()
            ->all();
    }

    /** @return array<string, string> every text-capable provider of config('ai.providers') => display label */
    public static function labels(): array
    {
        return collect(self::TEXT_CAPABLE_LABELS)->only(array_keys(config('ai.providers', [])))->all();
    }

    /** @return array<string, string> provider key => display label, for Select options */
    public static function options(): array
    {
        return collect(self::configured())
            ->mapWithKeys(fn (string $key): array => [$key => self::TEXT_CAPABLE_LABELS[$key]])
            ->all();
    }
}
