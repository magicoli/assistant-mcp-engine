<?php

namespace Magicoli\AssistantMcpEngine\Support;

/**
 * The providers of config('ai.providers') that can answer a chat prompt now: text-capable (cohere,
 * jina and voyageai are rerank/embedding only) and with a key in .env. It reads config so it cannot
 * drift from .env; the map below only gives display labels.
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
        return collect(config('ai.providers', []))
            ->only(array_keys(self::TEXT_CAPABLE_LABELS))
            ->filter(fn (array $provider): bool => filled($provider['key'] ?? null))
            ->keys()
            ->all();
    }

    /** @return array<string, string> provider key => display label, for Select options */
    public static function options(): array
    {
        return collect(self::configured())
            ->mapWithKeys(fn (string $key): array => [$key => self::TEXT_CAPABLE_LABELS[$key]])
            ->all();
    }
}
