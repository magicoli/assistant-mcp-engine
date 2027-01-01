<?php

use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Roles\Pages\CreateRole;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Roles\Pages\EditRole;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Roles\Pages\ListRoles;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;
use Magicoli\AssistantMcpEngine\Models\AssistantRole;
use Magicoli\AssistantMcpEngine\Models\AssistantSkill;
use Magicoli\AssistantMcpEngine\Models\McpTool;
use Magicoli\AssistantMcpEngine\Tests\Fixtures\User;

/** An assistant of a fresh owner, with a "builder" role holding one skill and the tools of the build family. */
function builderAssistant(): Assistant
{
    $owner = User::factory()->create();
    $assistant = Assistant::factory()->create(['owner_id' => $owner->id]);
    $role = AssistantRole::factory()->create(['owner_user_id' => $owner->id, 'slug' => 'builder']);
    $role->skills()->attach(AssistantSkill::factory()->create(['owner_user_id' => $owner->id, 'slug' => 'building']));
    $role->tools()->attach(McpTool::where('family', 'build')->pluck('id'));
    $assistant->roles()->attach($role);

    return $assistant;
}

describe('MCP tools', function () {
    test('the OpenSim tools are there, one family each, the social ones for everyone', function () {
        $seeded = require __DIR__.'/../../database/data/opensim-mcp-tools.php';

        expect(McpTool::count())->toBe(array_sum(array_map('count', $seeded)))
            ->and(McpTool::where('always', true)->pluck('family')->unique()->all())->toBe(['social'])
            ->and(McpTool::where('name', 'build_apply')->value('family'))->toBe('build')
            ->and(collect($seeded)->flatten()->duplicates()->all())->toBe([]);
    });
});

describe('roles', function () {
    test('an assistant uses the skills of its roles, and its own', function () {
        $assistant = builderAssistant();
        $other = Assistant::factory()->create(['owner_id' => $assistant->owner_id]);
        $own = AssistantSkill::factory()->forAssistant($assistant)->create();
        $skill = AssistantSkill::where('slug', 'building')->first();

        expect(AssistantSkill::forContext($assistant->owner, $assistant)->modelKeys())->toEqualCanonicalizing([$skill->id, $own->id])
            ->and(AssistantSkill::forContext($assistant->owner, $other)->modelKeys())->toBe([])
            ->and($skill->appliesTo($assistant))->toBeTrue()
            ->and($skill->appliesTo($other))->toBeFalse()
            ->and($skill->assistants()->modelKeys())->toBe([$assistant->id]);
    });

    test('an assistant gets the tools of its roles, and the social ones', function () {
        $assistant = builderAssistant();
        $names = $assistant->mcpTools()->pluck('name');

        expect($names)->toContain('build_apply', 'chat')
            ->and($names)->not->toContain('walk_to')
            ->and($assistant->mcpTools()->pluck('family')->unique()->sort()->values()->all())->toBe(['build', 'social'])
            ->and(Assistant::factory()->create()->mcpTools()->pluck('family')->unique()->all())->toBe(['social']);
    });

    test('a skill that becomes an assistant\'s own leaves its roles', function () {
        $assistant = builderAssistant();
        $skill = AssistantSkill::where('slug', 'building')->first();

        $skill->update(['owner_user_id' => null, 'owner_assistant_id' => $assistant->id]);

        expect($skill->roles()->count())->toBe(0);
    });
});

describe('roles page', function () {
    beforeEach(function () {
        $this->assistant = builderAssistant();
        $this->actingAs($this->assistant->owner);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->assistant);
    });

    test('a user makes a role of their skills and tools, listed by family', function () {
        $skill = AssistantSkill::where('slug', 'building')->first();
        $walk = McpTool::where('name', 'walk_to')->value('id');
        $photo = McpTool::where('name', 'photo_take')->value('id');

        Livewire::test(CreateRole::class)
            ->assertFormFieldExists('tool_families.movement')
            ->assertFormFieldDoesNotExist('tool_families.social')
            ->fillForm(['name' => 'Host', 'slug' => 'host', 'skills' => [$skill->id], 'tool_families' => ['movement' => [$walk], 'camera' => [$photo]]])
            ->call('create')
            ->assertHasNoFormErrors();

        $role = AssistantRole::where('slug', 'host')->sole();
        expect($role->owner_user_id)->toBe($this->assistant->owner_id)
            ->and($role->skills->modelKeys())->toBe([$skill->id])
            ->and($role->tools->pluck('name')->sort()->values()->all())->toBe(['photo_take', 'walk_to']);

        return $role;
    });

    test('the role page shows and saves its tools by family', function () {
        $role = AssistantRole::where('slug', 'builder')->sole();
        $apply = (string) McpTool::where('name', 'build_apply')->value('id');

        $form = Livewire::test(EditRole::class, ['record' => $role->getKey()]);
        expect($form->get('data.tool_families.build'))->toContain($apply)
            ->and($form->get('data.tool_families.movement'))->toBeEmpty();

        $form->fillForm(['tool_families' => ['build' => [$apply]]])->call('save')->assertHasNoFormErrors();

        expect($role->tools()->pluck('name')->all())->toBe(['build_apply']);
    });

    test('a user sees and edits only their own roles', function () {
        $foreign = AssistantRole::factory()->create();

        Livewire::test(ListRoles::class)
            ->assertCanSeeTableRecords(AssistantRole::where('owner_user_id', $this->assistant->owner_id)->get())
            ->assertCanNotSeeTableRecords([$foreign]);
        Livewire::test(EditRole::class, ['record' => $foreign->getKey()])->assertNotFound();
    });
});

describe('avatar tools route', function () {
    beforeEach(function () {
        $this->assistant = builderAssistant();
        $this->avatar = AssistantAvatar::factory()->for($this->assistant)->create();
        $this->token = $this->assistant->owner->createToken('connector', [AssistantAvatar::CONNECTOR_ABILITY, $this->avatar->connectorAbility()])->plainTextToken;
        $this->url = "/api/assistants/{$this->assistant->slug}/avatars/{$this->avatar->id}/tools";
    });

    test('the connector reads the tools of its assistant\'s roles', function () {
        $this->withToken($this->token)->getJson($this->url)
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJson(['roles' => ['builder']])
            ->assertJsonFragment(['build_apply'])
            ->assertJsonFragment(['chat'])
            ->assertJsonMissing(['walk_to']);
    });

    test('the connector learns the colleagues of its avatar', function () {
        $colleague = Assistant::factory()->for($this->assistant->owner, 'owner')->create();
        $names = [$this->avatar->full_name, AssistantAvatar::factory()->for($colleague)->create(['first_name' => 'Welma', 'last_name' => 'Host'])->full_name];
        AssistantAvatar::factory()->for($colleague)->create(['first_name' => 'Gone', 'enabled' => false]);
        AssistantAvatar::factory()->create(['first_name' => 'Stranger']);

        $this->withToken($this->token)->getJson($this->url)->assertOk()->assertJsonPath('team', $names);
    });

    test('the connector lists what it has: a new tool is added, in no family and no role', function () {
        $this->withToken($this->token)->postJson($this->url, ['tools' => [
            ['name' => 'build_apply', 'description' => 'Builds.'],
            ['name' => 'build_future', 'description' => 'A new tool.'],
        ]])->assertOk()->assertJsonMissing(['build_future']);

        expect(McpTool::where('name', 'build_future')->first())->family->toBeNull()->description->toBe('A new tool.')
            ->and(McpTool::where('name', 'build_apply')->count())->toBe(1);

        app('auth')->forgetGuards();
        $this->withToken($this->token)->postJson($this->url, ['tools' => [['name' => 'rm -rf']]])->assertUnprocessable();
    });

    test('only a connector token of that very avatar gets in', function () {
        $other = AssistantAvatar::factory()->for($this->assistant)->create();
        $otherToken = $this->assistant->owner->createToken('other', [AssistantAvatar::CONNECTOR_ABILITY, $other->connectorAbility()])->plainTextToken;

        $this->getJson($this->url)->assertUnauthorized();
        app('auth')->forgetGuards();
        $this->withToken($otherToken)->getJson($this->url)->assertForbidden();
        app('auth')->forgetGuards();
        $this->avatar->update(['enabled' => false]);
        $this->withToken($this->token)->getJson($this->url)->assertForbidden();
    });
});

describe('skill lists become roles', function () {
    test('skills held by the same assistants make one role, nobody gains or loses one', function () {
        $migration = require __DIR__.'/../../database/migrations/2026_12_25_120000_create_assistant_roles.php';
        $migration->down();

        $owner = User::factory()->create();
        [$pam, $julia, $nelly] = Assistant::factory()->count(3)->create(['owner_id' => $owner->id]);
        $skill = fn (string $slug): int => DB::table('assistant_skills')->insertGetId([
            'owner_user_id' => $owner->id, 'name' => ucfirst($slug), 'slug' => $slug, 'description' => 'd',
            'content' => 'c', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $lists = [
            'basics' => [$pam, $julia, $nelly], 'viewer' => [$pam, $julia, $nelly],
            'building' => [$pam, $julia], 'beds24' => [$pam, $julia], 'wordpress' => [$julia],
        ];
        foreach ($lists as $slug => $assistants) {
            $id = $skill($slug);
            foreach ($assistants as $assistant) {
                DB::table('assistant_assistant_skill')->insert(['assistant_id' => $assistant->id, 'assistant_skill_id' => $id]);
            }
        }
        $skillsOf = fn (): array => collect([$pam, $julia, $nelly])->mapWithKeys(fn (Assistant $assistant): array => [
            $assistant->id => AssistantSkill::forContext($owner, $assistant)->pluck('slug')->sort()->values()->all(),
        ])->all();

        $migration->up();

        expect(AssistantRole::orderBy('name')->get()->map(fn (AssistantRole $role): array => [$role->name, $role->assistants->count()])->all())
            ->toBe([['Basics, Viewer', 3], ['Beds24, Building', 2], ['Wordpress', 1]])
            ->and($skillsOf())->toBe([
                $pam->id => ['basics', 'beds24', 'building', 'viewer'],
                $julia->id => ['basics', 'beds24', 'building', 'viewer', 'wordpress'],
                $nelly->id => ['basics', 'viewer'],
            ])
            ->and($nelly->mcpTools()->count())->toBe(McpTool::count())
            ->and(Schema::hasTable('assistant_assistant_skill'))->toBeFalse();

        $migration->down();

        expect(DB::table('assistant_assistant_skill')->where('assistant_id', $julia->id)->count())->toBe(5)
            ->and(Schema::hasTable('assistant_roles'))->toBeFalse();

        $migration->up();
    });
});

describe('roles command', function () {
    beforeEach(function () {
        $this->owner = User::factory()->create(['email' => 'owner@example.org']);
        AssistantSkill::factory()->create(['owner_user_id' => $this->owner->id, 'slug' => 'building']);
        $this->file = tempnam(sys_get_temp_dir(), 'roles').'.php';
        file_put_contents($this->file, '<?php return '.var_export([
            'owner' => 'owner@example.org',
            'tools' => ['route_plan' => ['family' => 'build', 'description' => 'Plans a walk.']],
            'skills' => ['task-board' => ['name' => 'Task board', 'description' => 'How the board works.', 'content' => '- One card per task.']],
            'roles' => ['builder' => ['name' => 'Builder', 'skills' => ['building', 'task-board'], 'families' => ['build'], 'tools' => ['sit']]],
            'assistants' => ['julia' => ['name' => 'Julia Turing', 'roles' => ['builder'], 'about' => 'You are Julia Turing.', 'avatar' => [
                'first_name' => 'Julia', 'last_name' => 'Turing', 'login_uri' => 'http://grid.test:8002/', 'connector_url' => 'http://julia:8994/mcp',
            ]]],
        ], true).';');
    });

    test('creates the roles, the assistants and their avatars, and a second run changes nothing', function () {
        $this->artisan('assistant:roles', ['file' => $this->file])
            ->expectsOutputToContain('created role builder')
            ->expectsOutputToContain('created assistant julia')
            ->expectsOutputToContain('created avatar')
            ->assertSuccessful();

        $julia = Assistant::where('slug', 'julia')->sole();
        expect($julia->owner_id)->toBe($this->owner->id)
            ->and($julia->roles->pluck('slug')->all())->toBe(['builder'])
            ->and($julia->mcpTools()->pluck('name'))->toContain('build_apply', 'sit', 'chat', 'route_plan')
            ->and(McpTool::where('name', 'route_plan')->value('description'))->toBe('Plans a walk.')
            ->and($julia->avatars()->sole())->enabled->toBeTrue()->first_name->toBe('Julia')
            ->and($julia->option('ai.notes'))->toBe('You are Julia Turing.')
            ->and(AssistantSkill::forContext($this->owner, $julia)->pluck('slug')->sort()->values()->all())->toBe(['building', 'task-board'])
            ->and($julia->nextcloud_login)->toBeNull()
            ->and($julia->mailAccounts()->count())->toBe(0);

        $this->artisan('assistant:roles', ['file' => $this->file])
            ->doesntExpectOutputToContain('created')
            ->assertSuccessful();
        expect(AssistantRole::count())->toBe(1)->and(AssistantAvatar::count())->toBe(1);
    });

    test('a dry run changes nothing', function () {
        $this->artisan('assistant:roles', ['file' => $this->file, '--dry-run' => true])
            ->expectsOutputToContain('[dry run] created role builder')
            ->assertSuccessful();

        expect(AssistantRole::count())->toBe(0)->and(Assistant::where('slug', 'julia')->exists())->toBeFalse();
    });
});
