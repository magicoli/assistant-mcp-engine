<?php

namespace Magicoli\AssistantMcpEngine\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Magicoli\AssistantMcpEngine\Models\AssistantRole;

/**
 * @extends Factory<AssistantRole>
 */
class AssistantRoleFactory extends Factory
{
    protected $model = AssistantRole::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);
        $userModel = config('auth.providers.users.model');

        return [
            'owner_user_id' => $userModel::factory(),
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => fake()->sentence(),
        ];
    }
}
