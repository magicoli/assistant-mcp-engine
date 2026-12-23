<?php

namespace Magicoli\AssistantMcpEngine\Support\Ai;

use Filament\Support\Contracts\HasLabel;

/**
 * Where a model row applies: every channel, or one of them.
 */
enum ModelScope: string implements HasLabel
{
    case All = 'all';
    case Chat = 'chat';
    case Talk = 'talk';
    case InWorld = 'in_world';

    public function getLabel(): string
    {
        return __("assistants.models.scopes.{$this->value}");
    }
}
