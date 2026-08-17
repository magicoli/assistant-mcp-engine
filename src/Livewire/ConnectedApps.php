<?php

namespace Magicoli\AssistantMcpEngine\Livewire;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Joaopaulolndev\FilamentEditProfile\Concerns\HasUser;
use Joaopaulolndev\FilamentEditProfile\Livewire\BaseProfileForm;
use Laravel\Passport\Token;

/**
 * The user's own authorized OAuth clients (Claude, ChatGPT, ...) — Passport's own token model,
 * not Sanctum's: the plugin's built-in SanctumTokens component (see its own class, same package)
 * only ever queries Sanctum's PersonalAccessToken, so it never lists these. Same shape as that
 * component, deliberately: a table scoped to the current user with a revoke row-action, no
 * create action (grants only ever come from the OAuth flow itself, never created by hand here).
 *
 * One token row per authorization rather than one row per client: a user reconnecting the same
 * client repeatedly accumulates multiple rows. Left as-is for now — revisit only if that turns
 * out noisy in practice.
 */
class ConnectedApps extends BaseProfileForm implements HasTable
{
    use HasUser;
    use InteractsWithTable;

    protected string $view = 'profile.connected-apps';

    protected static int $sort = 45;

    public function mount(): void
    {
        $this->user = $this->getUser();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Token::query()
                ->where('user_id', $this->user->getKey())
                ->where('revoked', false))
            ->columns([
                TextColumn::make('client.name')
                    ->label(__('oauth.connected_apps.client')),
                TextColumn::make('scopes')
                    ->label(__('oauth.connected_apps.scopes'))
                    // Filament's table column reads the state before Eloquent's own array cast
                    // applies, so this still sees the raw JSON string, not the cast array.
                    ->formatStateUsing(fn (string $state): string => collect(json_decode($state, true))->join(', ')),
                TextColumn::make('created_at')
                    ->label(__('oauth.connected_apps.connected_at'))
                    ->date()
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                Action::make('revoke')
                    ->label(__('oauth.connected_apps.revoke'))
                    ->color('danger')
                    ->icon('heroicon-o-x-circle')
                    ->requiresConfirmation()
                    ->action(function (Token $record): void {
                        $record->revoke();

                        Notification::make()
                            ->success()
                            ->title(__('oauth.connected_apps.revoked_notification'))
                            ->send();
                    }),
            ])
            ->emptyStateHeading(__('oauth.connected_apps.empty_heading'))
            ->emptyStateDescription(__('oauth.connected_apps.empty_description'));
    }
}
