<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\Avatars\Pages;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\Avatars\AvatarResource;

class EditAvatar extends EditRecord
{
    protected static string $resource = AvatarResource::class;

    // Save sits with the other actions, last, Delete first, like EditMailAccount. "Add another avatar"
    // lives here because ListAvatars::mount() skips the list when there is exactly one avatar.
    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
            Action::make('addAnother')
                ->label(__('avatars.add_another'))
                ->icon('ri-user-add-line')
                ->color('gray')
                ->url(fn (): string => AvatarResource::getUrl('create')),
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
     * The 'encrypted' casts return plaintext: the password and the connector token must never reach the
     * Livewire payload of the edit page. AssistantAvatar::$hidden already keeps them out of the fill
     * data; dropped here too, so the form does not depend on it. dehydrated() on the fields keeps a
     * blank field from overwriting them on save.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        unset($data['password'], $data['connector_token']);

        return $data;
    }
}
