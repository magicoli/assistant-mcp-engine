<?php

namespace Magicoli\AssistantMcpEngine\Support\Ai;

use Illuminate\Support\Str;
use Laravel\Ai\Ai;
use Magicoli\AssistantMcpEngine\Models\Assistant;

/**
 * An assistant's own AI provider keys, put in place of the server's ones: each provider of a chain
 * the assistant has a key for becomes an on-demand provider (Ai::build) with the rest of its config.
 * laravel/ai forgets on-demand providers between queued jobs, so they are built where the work runs.
 */
class AssistantProviderKeys
{
    private const MARK = '-assistant-';

    /**
     * @param  array<string, ?string>  $providers  provider => model
     * @return array<string, ?string>
     */
    public static function apply(array $providers, ?Assistant $assistant): array
    {
        if (! $assistant) {
            return $providers;
        }

        return collect($providers)->mapWithKeys(function (?string $model, string $provider) use ($assistant): array {
            $key = $assistant->providerKey($provider);
            $config = config("ai.providers.{$provider}");

            if (blank($key) || ! is_array($config)) {
                return [$provider => $model];
            }

            $name = $provider.self::MARK.$assistant->getKey();
            Ai::build([...$config, 'name' => $name, 'key' => $key]);

            return [$name => $model];
        })->all();
    }

    /** The provider of config('ai.providers') behind a name built by apply(), or the name itself. */
    public static function provider(string $name): string
    {
        return Str::before($name, self::MARK);
    }
}
