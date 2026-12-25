<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\Roles\Pages;

use Magicoli\AssistantMcpEngine\Models\AssistantRole;
use Magicoli\AssistantMcpEngine\Models\McpTool;

/** The role form's tool lists, one per family: filled from the role's tools, saved back to them. */
trait RoleTools
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function fillToolLists(array $data, ?AssistantRole $role): array
    {
        $data['tool_families'] = $role?->tools()->where('always', false)->get()
            ->groupBy(fn ($tool): string => $tool->family ?? McpTool::NO_FAMILY)
            ->map(fn ($tools): array => $tools->pluck('id')->map(fn (int $id): string => (string) $id)->all())
            ->all() ?? [];

        return $data;
    }

    protected function saveToolLists(AssistantRole $role): void
    {
        $role->tools()->sync(collect($this->data['tool_families'] ?? [])->flatten()->filter()->map(fn ($id): int => (int) $id)->all());
    }
}
