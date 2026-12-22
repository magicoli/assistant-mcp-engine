<?php

use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Avatars\Pages\CreateAvatar;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Avatars\Pages\EditAvatar;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Avatars\Pages\ListAvatars;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;
use Magicoli\AssistantMcpEngine\Tests\Fixtures\User;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('app'));
});

/** Signs in the owner of a fresh Assistant and opens it as the panel's tenant. */
function actingAsAvatarOwner(): Assistant
{
    $owner = User::factory()->create();
    $assistant = Assistant::factory()->create(['owner_id' => $owner->id]);

    test()->actingAs($owner);
    Filament::setTenant($assistant);

    return $assistant;
}

/** @return array<string, mixed> */
function validAvatarForm(array $overrides = []): array
{
    return array_merge([
        'login_uri' => 'http://grid.example.test:8002',
        'first_name' => 'Pam',
        'last_name' => 'Molly',
        'password' => 'avatar-secret',
        'start_location' => 'last',
        'connector_url' => 'http://connector.example.test:8999/mcp',
        'connector_token' => 'connector-secret',
        'follow_up_seconds' => 0,
    ], $overrides);
}

describe('tenant scoping', function () {
    test('the list shows the current assistant\'s avatars only', function () {
        $assistant = actingAsAvatarOwner();
        $mine = AssistantAvatar::factory()->for($assistant)->count(2)->create();
        $sameOwnerOtherAssistant = AssistantAvatar::factory()
            ->for(Assistant::factory()->create(['owner_id' => auth()->id()]))
            ->create();
        $stranger = AssistantAvatar::factory()->create();

        Livewire::test(ListAvatars::class)
            ->assertCanSeeTableRecords($mine)
            ->assertCanNotSeeTableRecords([$sameOwnerOtherAssistant, $stranger]);
    });

    test('an avatar of another assistant cannot be opened', function () {
        actingAsAvatarOwner();
        $other = AssistantAvatar::factory()->create();

        Livewire::test(EditAvatar::class, ['record' => $other->getKey()])->assertNotFound();
    });

    test('a member who does not administer the assistant cannot reach avatars', function () {
        $assistant = Assistant::factory()->create();
        test()->actingAs(memberOf($assistant));
        Filament::setTenant($assistant);

        Livewire::test(ListAvatars::class)->assertForbidden();
        Livewire::test(CreateAvatar::class)->assertForbidden();
    });

    test('a new avatar belongs to the current assistant', function () {
        $assistant = actingAsAvatarOwner();

        Livewire::test(CreateAvatar::class)
            ->fillForm(validAvatarForm())
            ->call('create')
            ->assertHasNoFormErrors();

        expect(AssistantAvatar::sole()->assistant_id)->toBe($assistant->getKey())
            ->and($assistant->avatars()->count())->toBe(1);
    });
});

describe('secrets', function () {
    test('password and token are stored encrypted', function () {
        actingAsAvatarOwner();

        Livewire::test(CreateAvatar::class)
            ->fillForm(validAvatarForm())
            ->call('create')
            ->assertHasNoFormErrors();

        $raw = DB::table('assistant_avatars')->sole();
        $avatar = AssistantAvatar::sole();

        expect($raw->password)->not->toBe('avatar-secret')
            ->and($raw->connector_token)->not->toBe('connector-secret')
            ->and($avatar->password)->toBe('avatar-secret')
            ->and($avatar->connector_token)->toBe('connector-secret')
            ->and($avatar->toArray())->not->toHaveKeys(['password', 'connector_token']);
    });

    test('the edit page never carries the password or the token', function () {
        $assistant = actingAsAvatarOwner();
        $avatar = AssistantAvatar::factory()->for($assistant)->create([
            'password' => 'avatar-secret',
            'connector_token' => 'connector-secret',
        ]);

        $page = Livewire::test(EditAvatar::class, ['record' => $avatar->getKey()]);

        expect($page->get('data.password'))->toBeNull()
            ->and($page->get('data.connector_token'))->toBeNull()
            ->and(json_encode($page->snapshot))->not->toContain('avatar-secret')->not->toContain('connector-secret')
            ->and($page->html())->not->toContain('avatar-secret')->not->toContain('connector-secret');
    });

    test('saving with blank secrets keeps them, a typed one replaces it', function () {
        $assistant = actingAsAvatarOwner();
        $avatar = AssistantAvatar::factory()->for($assistant)->create([
            'password' => 'avatar-secret',
            'connector_token' => 'connector-secret',
        ]);

        Livewire::test(EditAvatar::class, ['record' => $avatar->getKey()])
            ->fillForm(['hover_text' => "Gudule's Agent", 'password' => 'new-secret'])
            ->call('save')
            ->assertHasNoFormErrors();

        $avatar->refresh();
        expect($avatar->hover_text)->toBe("Gudule's Agent")
            ->and($avatar->password)->toBe('new-secret')
            ->and($avatar->connector_token)->toBe('connector-secret');
    });
});

describe('validation', function () {
    test('login, password and connector are required on create', function () {
        actingAsAvatarOwner();

        Livewire::test(CreateAvatar::class)
            ->fillForm(validAvatarForm([
                'login_uri' => null, 'first_name' => null, 'last_name' => null,
                'password' => null, 'connector_url' => null,
            ]))
            ->call('create')
            ->assertHasFormErrors([
                'login_uri' => 'required', 'first_name' => 'required', 'last_name' => 'required',
                'password' => 'required', 'connector_url' => 'required',
            ]);

        expect(AssistantAvatar::count())->toBe(0);
    });

    test('a password longer than the 16 characters a grid client sends is refused', function () {
        actingAsAvatarOwner();

        Livewire::test(CreateAvatar::class)
            ->fillForm(validAvatarForm(['password' => str_repeat('a', 17)]))
            ->call('create')
            ->assertHasFormErrors(['password' => 'max']);

        Livewire::test(CreateAvatar::class)
            ->fillForm(validAvatarForm(['password' => str_repeat('a', 16)]))
            ->call('create')
            ->assertHasNoFormErrors();
    });

    test('addresses must be URLs, numbers in range, hover text within llSetText limits', function () {
        actingAsAvatarOwner();

        Livewire::test(CreateAvatar::class)
            ->fillForm(validAvatarForm([
                'login_uri' => 'not a url',
                'connector_url' => 'connector',
                'follow_up_seconds' => -1,
                'spending_cap' => -5,
                'hover_text' => str_repeat('x', 255),
            ]))
            ->call('create')
            ->assertHasFormErrors([
                'login_uri' => 'url',
                'connector_url' => 'url',
                'follow_up_seconds' => 'min',
                'spending_cap' => 'min',
                'hover_text' => 'max',
            ]);

        expect(AssistantAvatar::count())->toBe(0);
    });

    test('the same character can live on several grids, but only once per grid', function () {
        $assistant = actingAsAvatarOwner();
        AssistantAvatar::factory()->for($assistant)->create([
            'login_uri' => 'http://grid.example.test:8002', 'first_name' => 'Pam', 'last_name' => 'Molly',
        ]);

        Livewire::test(CreateAvatar::class)
            ->fillForm(validAvatarForm())
            ->call('create')
            ->assertHasFormErrors(['first_name' => 'unique']);

        Livewire::test(CreateAvatar::class)
            ->fillForm(validAvatarForm(['login_uri' => 'http://other-grid.example.test:8002']))
            ->call('create')
            ->assertHasNoFormErrors();

        expect($assistant->avatars()->count())->toBe(2);
    });

    test('the tools are a role plus extra tool names', function () {
        $assistant = actingAsAvatarOwner();

        Livewire::test(CreateAvatar::class)
            ->fillForm(validAvatarForm(['extra_tools' => ['photo take']]))
            ->call('create')
            ->assertHasFormErrors(['extra_tools.0' => 'regex']);

        Livewire::test(CreateAvatar::class)
            ->fillForm(validAvatarForm(['tool_role' => 'host', 'extra_tools' => ['photo_take']]))
            ->call('create')
            ->assertHasNoFormErrors();

        $avatar = $assistant->avatars()->sole();
        expect($avatar->extra_tools)->toBe(['photo_take'])
            ->and($avatar->toolNames())->toContain('get_status', 'chat', 'walk_to', 'photo_take');
    });

    test('a host finds things in its inventory and gives them', function () {
        $avatar = AssistantAvatar::factory()->for(actingAsAvatarOwner())->create(['tool_role' => 'host']);

        expect($avatar->toolNames())->toContain('inventory_list', 'bot_task_get', 'inventory_list_retrieve', 'inventory_list_clear', 'inventory_search', 'inventory_give_item')
            ->not->toContain('inventory_delete_item', 'inventory_move_item');
    });

    test('a host takes pictures with its viewer', function () {
        $avatar = AssistantAvatar::factory()->for(actingAsAvatarOwner())->create(['tool_role' => 'host']);

        expect($avatar->toolNames())->toContain('eyes_look', 'set_camera_heading', 'avatar_appearance_list_worn', 'set_profile_picture');
    });

    test('a host touches objects, answers their menus and has a home', function () {
        $avatar = AssistantAvatar::factory()->for(actingAsAvatarOwner())->create(['tool_role' => 'host']);

        expect($avatar->toolNames())->toContain('prim_touch', 'prim_touch_by_name', 'list_script_dialogs', 'script_dialog_choice', 'script_dialog_text_input', 'set_home', 'teleport_home');
    });

    test('leaves the group and its title to the viewer', function () {
        $avatar = AssistantAvatar::factory()->for(actingAsAvatarOwner())->create();

        Livewire::test(EditAvatar::class, ['record' => $avatar->getKey()])->assertFormFieldDoesNotExist('group_tag');

        expect(Schema::hasColumn('assistant_avatars', 'group_tag'))->toBeFalse();
    });

    test('the password is optional on edit', function () {
        $assistant = actingAsAvatarOwner();
        $avatar = AssistantAvatar::factory()->for($assistant)->create();

        Livewire::test(EditAvatar::class, ['record' => $avatar->getKey()])
            ->call('save')
            ->assertHasNoFormErrors();
    });
});
