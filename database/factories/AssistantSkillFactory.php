<?php

namespace Magicoli\AssistantMcpEngine\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantRole;
use Magicoli\AssistantMcpEngine\Models\AssistantSkill;

/**
 * @extends Factory<AssistantSkill>
 */
class AssistantSkillFactory extends Factory
{
    protected $model = AssistantSkill::class;

    /**
     * Default state is user-owned; forAssistant() gives the assistant-owned one.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->words(3, true);

        $userModel = config('auth.providers.users.model');

        return [
            'owner_user_id' => $userModel::factory(),
            'owner_assistant_id' => null,
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => fake()->sentence(),
            'content' => fake()->paragraphs(3, true),
            'is_active' => true,
        ];
    }

    /** Gives a user-owned skill to these assistants, through a role of its own. */
    public function enabledFor(Assistant ...$assistants): static
    {
        return $this->afterCreating(function (AssistantSkill $skill) use ($assistants): void {
            $role = AssistantRole::factory()->create(['owner_user_id' => $skill->owner_user_id]);
            $role->skills()->attach($skill);
            $role->assistants()->attach(array_map(fn (Assistant $assistant): int => $assistant->getKey(), $assistants));
        });
    }

    /** Assistant-owned instead of user-owned — see AssistantSkill::booted() for the exclusivity rule. */
    public function forAssistant(?Assistant $assistant = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'owner_user_id' => null,
            'owner_assistant_id' => $assistant?->getKey() ?? Assistant::factory(),
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }
}
