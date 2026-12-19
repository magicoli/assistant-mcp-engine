<?php

use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Tests\Fixtures\User;

/** Opens an assistant's MCP address with an API token. */
function initializeMcpWith(Assistant $assistant, string $token)
{
    auth()->forgetGuards();

    return test()->withHeaders(['Authorization' => "Bearer {$token}"])->postJson("/mcp/{$assistant->slug}/personal-assistant", [
        'jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize',
        'params' => ['protocolVersion' => '2025-06-18', 'capabilities' => [], 'clientInfo' => ['name' => 'test', 'version' => '1']],
    ], ['Accept' => 'application/json, text/event-stream']);
}

beforeEach(function () {
    config(['app.version' => '1.0']);
    $this->owner = User::factory()->create(['is_admin' => true]);
    [$this->first, $this->second] = Assistant::factory()->count(2)->create(['owner_id' => $this->owner->id]);
});

describe('an API token', function () {
    test('stays with the first assistant it reaches, every other address refuses it', function () {
        $token = $this->owner->createToken('bot')->plainTextToken;

        initializeMcpWith($this->first, $token)->assertSuccessful();
        initializeMcpWith($this->second, $token)->assertForbidden();
        initializeMcpWith($this->first, $token)->assertSuccessful();
    });

    test('bound to an assistant before any use is refused everywhere else', function () {
        $token = $this->owner->createToken('bot');
        $token->accessToken->forceFill(['assistant_id' => $this->first->id])->save();

        initializeMcpWith($this->second, $token->plainTextToken)->assertForbidden();
        initializeMcpWith($this->first, $token->plainTextToken)->assertSuccessful();
    });
});
