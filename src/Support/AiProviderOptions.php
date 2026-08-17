<?php

namespace Magicoli\AssistantMcpEngine\Support;

/**
 * Which of config('ai.providers') can actually answer a chat prompt right now.
 *
 * Not every driver defined there is text-capable (cohere/jina/voyageai are rerank/embedding
 * only — see laravel/ai's provider support table), and not every text-capable one has a key
 * in .env yet. A hand-picked list of "the good ones" would drift from .env the same way the
 * old hardcoded locale list drifted from lang/ — see App\Support\LocaleOptions. So this reads
 * config directly: text-capable AND has a key configured. The map below only supplies a
 * display label for the ones config knows about — it does not decide which providers exist.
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
