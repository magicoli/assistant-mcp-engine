<?php

namespace Magicoli\AssistantMcpEngine\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;

/**
 * @extends Factory<AssistantAvatar>
 */
class AssistantAvatarFactory extends Factory
{
    protected $model = AssistantAvatar::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'assistant_id' => Assistant::factory(),
            'login_uri' => 'http://'.fake()->domainName().':8002',
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'password' => fake()->password(),
            'start_location' => 'last',
            'connector_url' => 'http://'.fake()->domainName().':8999/mcp',
            'connector_token' => fake()->sha256(),
            'tool_role' => 'host',
            'extra_tools' => null,
            'group_tag' => null,
            'hover_text' => null,
            'wake_on_first_name' => false,
            'follow_up_seconds' => 0,
            'spending_cap' => null,
            'enabled' => true,
        ];
    }
}
