<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Tests\Fixtures\User;
use Magicoli\AssistantMcpEngine\Tests\TestCase;
use Spatie\Permission\Models\Role;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/**
 * A fresh member of $assistant's team: a Spatie role bound to that assistant (teams enabled), not
 * its owner.
 */
function memberOf(Assistant $assistant): User
{
    $user = User::factory()->create();

    setPermissionsTeamId($assistant->id);
    Role::firstOrCreate(['name' => 'member', 'guard_name' => 'web', 'team_id' => $assistant->id]);
    $user->assignRole('member');

    return $user;
}
