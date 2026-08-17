<?php

namespace Magicoli\AssistantMcpEngine\Support\Ai;

use Filament\Facades\Filament;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Models\AiModelOption;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Throwable;

/**
 * Where an assistant/user's own AI model choice cascades from, replacing
 * settings('ai.default')/settings('ai.model') for this specific purpose: that generic helper's
 * bottom fallback is a static config('ai.default') (always 'openai', never blank — see
 * config/ai.php), which would silently ignore whatever an admin picked as the app default in
 * the AiModelOption list instead. Assistant overrides User overrides the app's own designated
 * default/failover row (AiModelOption::default()/failoverOption()).
 *
 * An assistant/user's own override is stored as a single AiModelOption id
 * ('ai.default_option_id'/'ai.failover_option_id'), the same shape Chat's own per-conversation
 * picker uses — one id to keep in sync, never a provider+model string pair that could drift
 * from the list a row was picked from.
 *
 * $user/$assistant are optional, explicit overrides — a queued chat turn passes them, captured
 * before the turn is handed to a queue worker (neither auth()/Filament::getTenant() resolve
 * anything there). Anywhere else running in a normal request, omitting them just reads the
 * current one.
 */
class ResolveAiModel
{
    /**
     * @return array{0: ?string, 1: ?string} [provider, model]
     */
    public static function default(?AssistantUser $user = null, ?Assistant $assistant = null): array
    {
        [$provider, $model] = self::resolve('ai.default_option_id', AiModelOption::default(), $user, $assistant);

        // A safety net for "nothing configured yet" (a fresh install, before an admin has
        // curated the list at all) — never for a genuinely missing failover, see below.
        return $provider !== null ? [$provider, $model] : [config('ai.default'), null];
    }

    /**
     * @return array{0: string, 1: ?string}|null [provider, model], or null when nothing is
     *                                           configured anywhere in the cascade — a genuinely optional failover.
     */
    public static function failover(?AssistantUser $user = null, ?Assistant $assistant = null): ?array
    {
        [$provider, $model] = self::resolve('ai.failover_option_id', AiModelOption::failoverOption(), $user, $assistant);

        return $provider !== null ? [$provider, $model] : null;
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private static function resolve(string $optionIdKey, ?AiModelOption $fallback, ?AssistantUser $user, ?Assistant $assistant): array
    {
        $assistant ??= self::currentTenant();
        $user ??= auth()->user();

        foreach ([$assistant, $user] as $scope) {
            if (! $scope || blank($id = $scope->option($optionIdKey))) {
                continue;
            }

            if ($option = AiModelOption::find($id)) {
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
