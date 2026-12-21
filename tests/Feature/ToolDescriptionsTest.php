<?php

use Filament\Facades\Filament;
use Illuminate\Support\Facades\Lang;
use Laravel\Mcp\Server\Tool;
use Livewire\Livewire;
use Magicoli\AssistantMcpEngine\Filament\App\Widgets\ToolsWidget;
use Magicoli\AssistantMcpEngine\Mcp\Confirmation;
use Magicoli\AssistantMcpEngine\Mcp\ToolRegistry;
use Magicoli\AssistantMcpEngine\Mcp\Tools\ListMailAccountsTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\SendMailMessageTool;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Tests\Fixtures\User;
use Laravel\Mcp\Request as McpRequest;

/** @return array<int, Tool> */
function engineTools(): array
{
    return ToolRegistry::tools()->get();
}

describe('what the model reads', function () {
    test('each description is one or two short sentences', function () {
        foreach (engineTools() as $tool) {
            expect(mb_strlen($tool->description()))->toBeLessThanOrEqual(250, $tool->name());
        }
    });

    test('the tools that only read say so to MCP clients', function () {
        $readOnly = collect(engineTools())->filter(fn (Tool $tool): bool => ($tool->toArray()['annotations']['readOnlyHint'] ?? false) === true);

        expect($readOnly->map->name()->values()->all())->toContain('list_mail_accounts', 'read_mail_attachment', 'get_memory', 'read_file')
            ->not->toContain('send_mail_message', 'read_mail_message', 'write_file');
    });

    test('the confirmed argument says to leave it out first', function () {
        expect((new SendMailMessageTool)->toArray()['inputSchema']['properties']['confirmed']['description'])->toBe(Confirmation::ARGUMENT);
    });
});

describe('rules read with the result', function () {
    test('list_mail_accounts says what templates_folder, has_signature and always_bcc ask of the assistant', function () {
        $account = mailAccountWith([], ['always_bcc' => 'archive@example.com']);
        $json = json_decode((string) (new ListMailAccountsTool($account->user, $account->assistants->first()))->handle(new McpRequest([]))->content(), true);

        expect($json['notice'])->toContain('templates_folder')->toContain('never write one yourself')->toContain('never add them yourself')
            ->and($json['accounts'][0])->toMatchArray(['id' => $account->id, 'has_signature' => true, 'always_bcc' => 'archive@example.com']);
    });

    test('a mail preview says to wait for the person\'s yes to this exact text', function () {
        $note = callMailTool(SendMailMessageTool::class, mailAccountWith([]))['json']['note'];

        expect($note)->toContain('nothing was saved')->toContain('explicit yes to this preview')->toContain('general instruction');
    });

});

describe('what people read on the dashboard', function () {
    test('every tool has a name and a short line in each language', function (string $locale) {
        app()->setLocale($locale);

        foreach (engineTools() as $tool) {
            expect(Lang::has("tools.registered.{$tool->name()}.name", $locale, false))->toBeTrue("{$locale}: {$tool->name()}")
                ->and(Lang::has("tools.registered.{$tool->name()}.summary", $locale, false))->toBeTrue("{$locale}: {$tool->name()}");
        }
    })->with(['en', 'fr', 'nl']);

    test('the widget shows them in the person\'s language, not the model\'s description', function () {
        $user = User::factory()->create();
        $assistant = Assistant::factory()->create(['owner_id' => $user->id]);
        app()->setLocale('fr');
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($assistant);

        Livewire::test(ToolsWidget::class)
            ->assertSee('Infos de connexion')->assertSee('get_connection_info')
            ->assertDontSee(engineTools()[1]->description());
    });

    test('a tool without a translation falls back to its title and description', function () {
        $tool = new class extends Tool
        {
            use Magicoli\AssistantMcpEngine\Mcp\Concerns\HasToolAvailability;

            protected string $name = 'untranslated_tool';

            protected string $title = 'Untranslated';

            protected string $description = 'Does something.';
        };

        expect($tool->label())->toBe('Untranslated')->and($tool->summary())->toBe('Does something.');
    });
});
