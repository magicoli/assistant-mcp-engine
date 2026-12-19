<?php

namespace Magicoli\AssistantMcpEngine\Support\Ai;

use Filament\Facades\Filament;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAiModelOption;
use Throwable;

/**
 * The AI model of an assistant or user: the Assistant override, else the User override, else the app's
 * designated AssistantAiModelOption::default()/failoverOption(). It replaces
 * settings('ai.default')/settings('ai.model'), whose fallback is the static config('ai.default'). An
 * override is a single AssistantAiModelOption id ('ai.default_option_id'/'ai.failover_option_id'), the
 * shape Chat's per-conversation picker uses.
 *
 * $user and $assistant are optional explicit overrides: a queued chat turn passes them, since neither
 * auth() nor Filament::getTenant() resolve in a queue worker; elsewhere, omitting them reads the
 * current ones.
 */
class ResolveAiModel
{
    /**
     * @return array{0: ?string, 1: ?string} [provider, model]
     */
    public static function default(?AssistantUser $user = null, ?Assistant $assistant = null): array
    {
        [$provider, $model] = self::resolve('ai.default_option_id', AssistantAiModelOption::default(), $user, $assistant);

        // A safety net for "nothing configured yet" (a fresh install, before an admin has
        // curated the list at all) — never for a genuinely missing failover, see below.
        return $provider !== null ? [$provider, $model] : [config('ai.default'), null];
    }

    /**
     * The providers a turn tries in order: $primary (else the resolved default), then the failover
     * when it is another provider — laravel/ai's own failover array.
     *
     * @param  array{0: ?string, 1: ?string}|null  $primary
     * @return array<string, ?string> provider => model
     */
    public static function chain(?AssistantUser $user = null, ?Assistant $assistant = null, ?array $primary = null): array
    {
        [$primaryProvider, $primaryModel] = $primary ?? self::default($user, $assistant);
        $providers = [$primaryProvider => $primaryModel];
        $failover = self::failover($user, $assistant);

        if ($failover && $failover[0] !== $primaryProvider) {
            $providers[$failover[0]] = $failover[1];
        }

        return $providers;
    }

    /**
     * @return array{0: string, 1: ?string}|null [provider, model], or null when nothing is
     *                                           configured anywhere in the cascade — a genuinely optional failover.
     */
    public static function failover(?AssistantUser $user = null, ?Assistant $assistant = null): ?array
    {
        [$provider, $model] = self::resolve('ai.failover_option_id', AssistantAiModelOption::failoverOption(), $user, $assistant);

        return $provider !== null ? [$provider, $model] : null;
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private static function resolve(string $optionIdKey, ?AssistantAiModelOption $fallback, ?AssistantUser $user, ?Assistant $assistant): array
    {
        $assistant ??= self::currentTenant();
        $user ??= auth()->user();

        foreach ([$assistant, $user] as $scope) {
            if (! $scope || blank($id = $scope->option($optionIdKey))) {
                continue;
            }

            if ($option = AssistantAiModelOption::find($id)) {
                return [$option->provider, $option->model];
            }
        }

        return [$fallback?->provider, $fallback?->model];
    }

    private static function currentTenant(): ?Assistant
    {
        try {
            return Filament::getTenant();
        } catch (Throwable) {
            return null;
        }
    }
}
