<?php

namespace Magicoli\AssistantMcpEngine\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantMemory;

/**
 * @extends Factory<AssistantMemory>
 */
class AssistantMemoryFactory extends Factory
{
    protected $model = AssistantMemory::class;

    /**
     * Default state is user-owned — see forAssistant() for the other side of the
     * exclusive-ownership invariant enforced by AssistantMemory::booted().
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
            'assistant_id' => null,
            'category' => fake()->randomElement(['user', 'topics', 'projects', 'people']),
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => fake()->sentence(),
            'content' => fake()->paragraphs(3, true),
            'is_active' => true,
        ];
    }

    public function category(string $category): static
    {
        return $this->state(fn (array $attributes): array => [
            'category' => $category,
        ]);
    }

    /** Narrows a user-owned memory to one specific assistant instead of all of the owner's own. */
    public function scopedToAssistant(?Assistant $assistant = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'assistant_id' => $assistant?->getKey() ?? Assistant::factory(),
        ]);
    }

    /** Assistant-owned instead of user-owned — see AssistantMemory::booted() for the exclusivity rule. */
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
