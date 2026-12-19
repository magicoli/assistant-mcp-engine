<?php

namespace Magicoli\AssistantMcpEngine\Tests\Fixtures;

use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Magicoli\AssistantMcpEngine\Contracts\AssistantToolGroup;
use Magicoli\AssistantMcpEngine\Mcp\Concerns\HasToolAvailability;
use Magicoli\AssistantMcpEngine\Models\Assistant;

#[Name('get_weather')]
#[Description('The weather.')]
class HostTool extends Tool
{
    use HasToolAvailability;

    public function __construct(public ?Assistant $assistant = null) {}

    public function group(): AssistantToolGroup
    {
        return HostToolGroup::Weather;
    }

    public function handle(): Response
    {
        return Response::text('Sunny');
    }
}
