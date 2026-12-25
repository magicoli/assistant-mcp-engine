<?php

namespace Magicoli\AssistantMcpEngine\Support\Ai;

use Filament\Support\Contracts\HasLabel;

/**
 * What an assistant uses a model for: one row of its Models table each.
 */
enum ModelUse: string implements HasLabel
{
    case Conversation = 'conversation';
    case Failover = 'failover';
    case Summary = 'summary';
    case Task = 'task';

    public function getLabel(): string
    {
        return __("assistants.models.uses.{$this->value}");
    }
}
