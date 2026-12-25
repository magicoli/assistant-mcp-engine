<?php

namespace Magicoli\AssistantMcpEngine\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Magicoli\AssistantMcpEngine\Models\McpTool;

/**
 * @extends Factory<McpTool>
 */
class McpToolFactory extends Factory
{
    protected $model = McpTool::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'server' => McpTool::OPENSIM,
            'name' => Str::snake(fake()->unique()->words(3, true)),
            'family' => 'build',
            'always' => false,
        ];
    }
}
