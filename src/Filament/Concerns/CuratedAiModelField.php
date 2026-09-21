<?php

namespace Magicoli\AssistantMcpEngine\Filament\Concerns;

use Magicoli\AssistantMcpEngine\Models\AssistantAiModelOption;
use Closure;
use Filament\Forms\Components\Select;

/**
 * One Select per override (an assistant's default, its failover, Chat's per-conversation picker)
 * sourced from AssistantAiModelOption::availableForAssistants(), the admin-curated list. The stored
 * value is the row's id, not a provider+model string pair.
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
