<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\Roles\Pages;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Roles\RoleResource;

class EditRole extends EditRecord
{
    use RoleTools;

    protected static string $resource = RoleResource::class;

    // House convention: Save up here with the other actions, last, Delete first.
    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
            Action::make('save')
                ->label(__('common.save'))
                ->action('save')
                ->keyBindings(['mod+s']),
        ];
    }

    protected function getFormActions(): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return $this->fillToolLists($data, $this->record);
    }

    protected function afterSave(): void
    {
        $this->saveToolLists($this->record);
    }
}
