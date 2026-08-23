<?php

namespace Magicoli\AssistantMcpEngine\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Magicoli\AssistantMcpEngine\Models\AssistantAiModelOption;

/**
 * @extends Factory<AssistantAiModelOption>
 */
class AssistantAiModelOptionFactory extends Factory
{
    protected $model = AssistantAiModelOption::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'label' => null,
            'provider' => 'openai',
            'model' => fake()->unique()->slug(2),
            'is_default' => false,
            'is_failover' => false,
            'is_available' => true,
        ];
    }
}
