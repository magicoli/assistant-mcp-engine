<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\Memories\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Arr;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Memories\MemoryResource;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Memories\Schemas\MemoryForm;

class CreateMemory extends CreateRecord
{
    protected static string $resource = MemoryResource::class;

    /**
     * The server-side enforcement behind the owner_type Radio's ->visible() guard: re-derives the owner
     * columns instead of trusting owner_type (see MemoryForm::ownerColumns()).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return [...Arr::except($data, 'owner_type'), ...MemoryForm::ownerColumns($data['owner_type'] ?? null)];
    }
}
