<?php

namespace Magicoli\AssistantMcpEngine\Filament\Concerns;

use Magicoli\AssistantMcpEngine\Models\AssistantAiModelOption;
use Closure;
use Filament\Forms\Components\Select;

/**
 * One Select per override (an assistant's own default, an assistant's own failover, Chat's own
 * per-conversation picker...) sourced from AssistantAiModelOption::availableForAssistants() — the
 * admin-curated list is the only place these choices come from now, see that model's own
 * docblock. The stored value is the row's own id, not a provider+model string pair: one id to
 * keep in sync, never two strings that could drift from the list a row was picked from.
 */
class CuratedAiModelField
{
    public static function make(string $field, string $label, ?string $helperText, ?Closure $placeholder = null): Select
    {
        return Select::make($field)
            ->label($label)
            ->helperText($helperText)
            ->placeholder($placeholder)
            ->options(fn (): array => AssistantAiModelOption::availableForAssistants()->get()
                ->mapWithKeys(fn (AssistantAiModelOption $option): array => [$option->id => $option->display_label])
                ->all())
            ->native(false)
            ->searchable();
    }
}
