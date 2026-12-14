<?php

namespace Magicoli\AssistantMcpEngine\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantMemory;

/**
 * @extends Factory<AssistantMemory>
 */
class AssistantMemoryFactory extends Factory
{
    protected $model = AssistantMemory::class;

    /**
     * Default state is user-owned, in a new assistant; forAssistant() gives the assistant-owned one.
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
            'assistant_id' => Assistant::factory(),
            'category' => fake()->randomElement(['user', 'topics', 'projects', 'people']),
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => fake()->sentence(),
            'content' => '- '.implode("\n- ", fake()->sentences(3)),
            'is_active' => true,
        ];
    }

    public function category(string $category): static
    {
        return $this->state(fn (array $attributes): array => [
            'category' => $category,
        ]);
    }

    /** A user-owned memory of $user, living in $assistant. */
    public function of(AssistantUser $user, Assistant $assistant): static
    {
        return $this->state(fn (array $attributes): array => [
            'owner_user_id' => $user->getAuthIdentifier(),
            'assistant_id' => $assistant->getKey(),
        ]);
    }

    /** Assistant-owned instead of user-owned — see AssistantMemory::booted() for the exclusivity rule. */
    public function forAssistant(?Assistant $assistant = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'owner_user_id' => null,
            'owner_assistant_id' => $assistant?->getKey() ?? Assistant::factory(),
            'assistant_id' => null,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }
}
