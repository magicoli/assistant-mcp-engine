<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\Avatars\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Avatars\AvatarResource;

class ListAvatars extends ListRecords
{
    protected static string $resource = AvatarResource::class;

    /**
     * Skips the list when there is nothing to choose between: no avatar goes straight to creating the
     * first one, exactly one straight to it.
     */
    public function mount(): void
    {
        parent::mount();

        $avatars = AvatarResource::getEloquentQuery()->pluck('id');

        if ($avatars->isEmpty()) {
            $this->redirect(AvatarResource::getUrl('create'));

            return;
        }

        if ($avatars->count() === 1) {
            $this->redirect(AvatarResource::getUrl('edit', ['record' => $avatars->first()]));
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
