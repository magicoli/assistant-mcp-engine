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
    case Visitor = 'visitor';

    /**
     * The scopes a row is looked for in, this one first; every channel comes after them all.
     *
     * @return list<self>
     */
    public function lookup(): array
    {
        return $this === self::Visitor ? [self::Visitor, self::InWorld] : [$this];
    }

    public function getLabel(): string
    {
        return __("assistants.models.scopes.{$this->value}");
    }
}
