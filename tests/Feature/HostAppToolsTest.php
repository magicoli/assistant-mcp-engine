<?php

use Filament\Facades\Filament;
use Livewire\Livewire;
use Magicoli\AssistantMcpEngine\Ai\Agents\PersonalAssistant;
use Magicoli\AssistantMcpEngine\Filament\App\Widgets\ToolsWidget;
use Magicoli\AssistantMcpEngine\Mcp\ToolRegistry;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Support\InstructionsBuilder;
use Magicoli\AssistantMcpEngine\Tests\Fixtures\HostTool;
use Magicoli\AssistantMcpEngine\Tests\Fixtures\User;

describe('a host app\'s own tools', function () {
    beforeEach(function () {
        $this->user = User::factory()->create();
        $this->assistant = Assistant::factory()->create();
        config(['assistant-mcp-engine.tools' => [HostTool::class]]);
    });

    test('come after the engine\'s, with the assistant they work for', function () {
        $tool = last(ToolRegistry::tools()->assistant($this->assistant)->get());

        expect($tool)->toBeInstanceOf(HostTool::class)
            ->and($tool->assistant)->toBe($this->assistant)
            ->and(collect((new PersonalAssistant($this->user, $this->assistant))->tools())->whereInstanceOf(HostTool::class))->toHaveCount(1);
    });

    test('show under their own group in the tools widget', function () {
        $this->actingAs($this->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->assistant);

        Livewire::test(ToolsWidget::class)->assertSee('Weather')->assertSee('get_weather');
    });

    test('bring their instructions, none without them', function () {
        $without = InstructionsBuilder::build($this->assistant, $this->user);
        config(['prompts.app' => 'Say the weather only from get_weather.']);

        expect(InstructionsBuilder::build($this->assistant, $this->user))->toContain('Say the weather only from get_weather.')
            ->and($without)->not->toContain('get_weather')->not->toContain("\n\n\n");
    });
});
