<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\MailAccounts;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\MailAccounts\Pages\CreateMailAccount;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\MailAccounts\Pages\EditMailAccount;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\MailAccounts\Pages\ListMailAccounts;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\MailAccounts\Schemas\MailAccountForm;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\MailAccounts\Tables\MailAccountsTable;
use Magicoli\AssistantMcpEngine\Filament\Concerns\HasCountAwareNavigationLabel;
use Magicoli\AssistantMcpEngine\Models\AssistantMailAccount;

class MailAccountResource extends Resource
{
    use HasCountAwareNavigationLabel;

    protected static ?string $model = AssistantMailAccount::class;

    protected static string|BackedEnum|null $navigationIcon = 'ri-mail-ai-line';

    /**
     * AssistantMailAccount belongs to a User, not to this panel's tenant (Assistant) — without this,
     * Filament::registerTenancyModelGlobalScope() (run unconditionally for every resource on a
     * tenanted panel) adds a scope expecting an "assistant" relationship on AssistantMailAccount, which
     * doesn't exist, and every query on this resource throws:
     * "The model [App\Models\AssistantMailAccount] does not have a relationship named [assistant]".
     * Scoped by user_id below instead — see getEloquentQuery().
     */
    protected static bool $isScopedToTenant = false;

    public static function getModelLabel(): string
    {
        return __('mail_accounts.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('mail_accounts.plural_label');
    }

    // "Mail account" for the nav item when there's nothing to browse (0 or 1 — the index page
    // itself redirects straight past the list in both cases, see ListMailAccounts::mount()) —
    // the plural only actually means something once there's a list to show. No
    // navigationRecordCount() override needed: HasCountAwareNavigationLabel's own default
    // already reuses getEloquentQuery() below, which is exactly this same user_id scope.
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('user_id', auth()->id());
    }

    public static function form(Schema $schema): Schema
    {
        return MailAccountForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return MailAccountsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMailAccounts::route('/'),
            'create' => CreateMailAccount::route('/create'),
            'edit' => EditMailAccount::route('/{record}/edit'),
        ];
    }
}
