<?php

namespace Magicoli\AssistantMcpEngine\Livewire;

use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Joaopaulolndev\FilamentEditProfile\Livewire\SanctumTokens;

/**
 * The plugin's API tokens section, with the window that shows a new token once. Filament only opens an
 * action called by its own name, and the plugin names this one "token".
 */
class ApiTokens extends SanctumTokens
{
    public function showTokenAction(): Action
    {
        return parent::showTokenAction()
            ->name('showToken')
            ->schema([
                TextInput::make('token')
                    ->hiddenLabel()
                    ->helperText(__('filament-edit-profile::default.token_helper_text'))
                    ->readOnly()
                    ->copyable(),
            ]);
    }
}
