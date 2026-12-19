<?php

namespace Magicoli\AssistantMcpEngine\Tests\Fixtures;

use Magicoli\AssistantMcpEngine\Contracts\AssistantToolGroup;

enum HostToolGroup: string implements AssistantToolGroup
{
    case Weather = 'weather';

    public function label(): string
    {
        return 'Weather';
    }

    public function requirement(): ?string
    {
        return null;
    }

    public function configUrl(): ?string
    {
        return null;
    }
}
