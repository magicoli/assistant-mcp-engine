<?php

namespace Magicoli\AssistantMcpEngine\Support\Ai;

use Filament\Facades\Filament;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAiModelOption;
use Throwable;

/**
 * The AI model of an assistant or user for a use (conversation, failover, summary) on a channel: the
 * assistant's Models table row for that use and channel, else its row for every channel, else the
 * User override, else the app's designated AssistantAiModelOption::default()/failoverOption(). A row
 * and a user override hold a single AssistantAiModelOption id: the assistant's rows live in its
 * 'ai.models' option, the user's in 'ai.default_option_id'/'ai.failover_option_id'.
 *
 * $user and $assistant are optional explicit overrides: a queued chat turn passes them, since neither
 * auth() nor Filament::getTenant() resolve in a queue worker; elsewhere, omitting them reads the
 * current ones.
 */
class ResolveAiModel
{
    /** The user-level option of each use; a summary has none. */
    private const USER_OPTIONS = [
        'conversation' => 'ai.default_option_id',
        'failover' => 'ai.failover_option_id',
    ];

    /**
     * @return array{0: ?string, 1: ?string} [provider, model]
     */
    public static function default(?AssistantUser $user = null, ?Assistant $assistant = null, ModelScope $scope = ModelScope::All): array
    {
        [$provider, $model] = self::resolve(ModelUse::Conversation, $scope, AssistantAiModelOption::default(), $user, $assistant);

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
    public static function chain(?AssistantUser $user = null, ?Assistant $assistant = null, ?array $primary = null, ModelScope $scope = ModelScope::All): array
    {
        [$primaryProvider, $primaryModel] = $primary ?? self::default($user, $assistant, $scope);
        $providers = [$primaryProvider => $primaryModel];
        $failover = self::failover($user, $assistant, $scope);

        if ($failover && $failover[0] !== $primaryProvider) {
            $providers[$failover[0]] = $failover[1];
        }

        return $providers;
    }

    /**
     * The providers that summarise a long conversation: its Summary row, then the failover, else the
     * conversation's own chain $conversation.
     *
     * @param  array<string, ?string>  $conversation  provider => model
     * @return array<string, ?string> provider => model
     */
    public static function summary(array $conversation, ?AssistantUser $user = null, ?Assistant $assistant = null, ModelScope $scope = ModelScope::All): array
    {
        [$provider, $model] = self::resolve(ModelUse::Summary, $scope, null, $user, $assistant);

        return $provider !== null ? self::chain($user, $assistant, [$provider, $model], $scope) : $conversation;
    }

    /**
     * @return array{0: string, 1: ?string}|null [provider, model], or null when nothing is
     *                                           configured anywhere in the cascade — a genuinely optional failover.
     */
    public static function failover(?AssistantUser $user = null, ?Assistant $assistant = null, ModelScope $scope = ModelScope::All): ?array
    {
        [$provider, $model] = self::resolve(ModelUse::Failover, $scope, AssistantAiModelOption::failoverOption(), $user, $assistant);

        return $provider !== null ? [$provider, $model] : null;
    }

    /**
     * The model of the assistant's background tasks: its Task row, else null (the conversation's own).
     *
     * @return array{0: string, 1: ?string}|null [provider, model]
     */
    public static function task(?Assistant $assistant = null, ?string $kind = null): ?array
    {
        if ($kind && ($row = self::row(self::kindUse($kind), ModelScope::InWorld, $assistant)) && ($option = AssistantAiModelOption::find($row['option_id'] ?? null))) {
            return [$option->provider, $option->model];
        }

        [$provider, $model] = self::resolve(ModelUse::Task, ModelScope::InWorld, null, null, $assistant);

        return $provider !== null ? [$provider, $model] : null;
    }

    /**
     * The use of a model row for one kind of background work (see Assistant::experts()): its own row, else
     * the Task row's limits apply (taskUse()).
     */
    public static function kindUse(string $kind): string
    {
        return ModelUse::Task->value.':'.$kind;
    }

    /** The row use a task of this kind takes its limits from: its kind's row when there is one, else Task. */
    public static function taskUse(?Assistant $assistant, ?string $kind): ModelUse|string
    {
        return $kind && self::row(self::kindUse($kind), ModelScope::InWorld, $assistant) ? self::kindUse($kind) : ModelUse::Task;
    }

    /**
     * The token limits of the assistant's row for this use and channel (else its row for every
     * channel): 'input' bounds what a turn sends (the conversation is summarised before it passes
     * it), 'output' bounds an answer, 'effort' is the reasoning effort asked of an OpenAI-compatible
     * 'provider' (the row's own). Null where the row sets none, or without a row.
     *
     * @return array{input: ?int, output: ?int, effort: ?string, provider: ?string}
     */
    public static function limits(?Assistant $assistant = null, ModelScope $scope = ModelScope::All, ModelUse|string $use = ModelUse::Conversation): array
    {
        $row = self::row($use, $scope, $assistant);
        $limit = fn (string $key): ?int => filled($row[$key] ?? null) && (int) $row[$key] > 0 ? (int) $row[$key] : null;

        return [
            'input' => $limit('input_limit'),
            'output' => $limit('output_limit'),
            'effort' => filled($row['reasoning_effort'] ?? null) ? (string) $row['reasoning_effort'] : null,
            'provider' => filled($row['option_id'] ?? null) ? AssistantAiModelOption::find($row['option_id'])?->provider : null,
        ];
    }

    /**
     * The assistant's row for this use and channel, else its row for every channel.
     *
     * @return array<string, mixed>|null
     */
    private static function row(ModelUse|string $use, ModelScope $scope, ?Assistant $assistant): ?array
    {
        $assistant ??= self::currentTenant();
        $rows = collect($assistant?->option('ai.models', []) ?? [])->where('use', $use instanceof ModelUse ? $use->value : $use);

        foreach ([...$scope->lookup(), ModelScope::All] as $each) {
            if ($row = $rows->firstWhere('scope', $each->value)) {
                return $row;
            }
        }

        return null;
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private static function resolve(ModelUse $use, ModelScope $scope, ?AssistantAiModelOption $fallback, ?AssistantUser $user, ?Assistant $assistant): array
    {
        $assistant ??= self::currentTenant();
        $user ??= auth()->user();
        $rows = collect($assistant?->option('ai.models', []) ?? [])->where('use', $use->value);

        $ids = [
            ...array_map(fn (ModelScope $each) => $rows->firstWhere('scope', $each->value)['option_id'] ?? null, $scope->lookup()),
            $rows->firstWhere('scope', ModelScope::All->value)['option_id'] ?? null,
        ];

        foreach (array_filter($ids, 'filled') as $id) {
            if ($option = AssistantAiModelOption::find($id)) {
                return [$option->provider, $option->model];
            }
        }

        return self::beyondRows($use, $fallback, $user);
    }

    /**
     * What an assistant without a row for $use gets, the same resolution its turns go through: the user's
     * own choice, then the app's (its designated model row, then its settings). Shown on the assistant's
     * Models table as "Default" and "Fallback".
     *
     * @return array{0: ?string, 1: ?string} [provider, model], [null, null] when nothing is set anywhere
     */
    public static function withoutRow(ModelUse $use, ?AssistantUser $user = null): array
    {
        $fallback = match ($use) {
            ModelUse::Conversation => AssistantAiModelOption::default(),
            ModelUse::Failover => AssistantAiModelOption::failoverOption(),
            default => null,
        };

        return self::beyondRows($use, $fallback, $user ?? auth()->user());
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private static function beyondRows(ModelUse $use, ?AssistantAiModelOption $fallback, ?AssistantUser $user): array
    {
        $chosen = isset(self::USER_OPTIONS[$use->value]) ? AssistantAiModelOption::find($user?->option(self::USER_OPTIONS[$use->value])) : null;

        if ($chosen) {
            return [$chosen->provider, $chosen->model];
        }

        // The conversation model a user or the app picked by provider and model (Settings), not as a model row.
        if ($use === ModelUse::Conversation && ($picked = self::picked((array) ($user?->option('ai') ?? [])))) {
            return $picked;
        }

        if ($fallback) {
            return [$fallback->provider, $fallback->model];
        }

        if ($use === ModelUse::Conversation && ($picked = self::picked((array) data_get(self::appSettings(), 'ai', [])))) {
            return $picked;
        }

        return [null, null];
    }

    /**
     * A provider and its model as the Settings forms keep them: 'default', then 'models'[provider] or 'model'.
     *
     * @param  array<string, mixed>  $ai
     * @return array{0: string, 1: ?string}|null
     */
    private static function picked(array $ai): ?array
    {
        $provider = $ai['default'] ?? null;

        if (blank($provider)) {
            return null;
        }

        $model = $ai['models'][$provider] ?? $ai['model'] ?? null;

        return [$provider, filled($model) ? $model : null];
    }

    private static function appSettings(): ?object
    {
        try {
            return app(config('assistant-mcp-engine.general_settings_class', 'App\\Settings\\GeneralSettings'));
        } catch (Throwable) {
            return null;
        }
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
