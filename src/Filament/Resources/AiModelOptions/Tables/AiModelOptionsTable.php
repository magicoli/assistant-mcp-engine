<?php

namespace Magicoli\AssistantMcpEngine\Filament\Resources\AiModelOptions\Tables;

use Magicoli\AssistantMcpEngine\Models\AssistantAiModelOption;
use Magicoli\AssistantMcpEngine\Support\AiProviderOptions;
use Magicoli\AssistantMcpEngine\Support\LocalizedDate;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class AiModelOptionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('display_label')
            ->columns([
                TextColumn::make('display_label')
                    ->label(__('ai_model_options.label_field'))
                    // display_label is a PHP-side accessor (label, or "provider / model" when
                    // blank), not a real column — plain ->sortable() emits `order by
                    // "display_label"`, which SQLite silently accepts as a no-op (an unresolved
                    // double-quoted identifier falls back to a string literal there) rather
                    // than erroring, so nothing ever visibly happens. COALESCE(label, provider)
                    // mirrors that same fallback in SQL, portable across SQLite and MariaDB.
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query
                        ->orderByRaw('COALESCE(label, provider) '.$direction)
                        ->orderBy('model', $direction))
                    ->searchable(),
                TextColumn::make('provider')
                    ->label(__('common.ai_provider'))
                    ->formatStateUsing(fn (string $state): string => AiProviderOptions::options()[$state] ?? $state)
                    ->badge()
                    ->sortable()
                    ->searchable(),
                TextColumn::make('model')
                    ->label(__('common.model'))
                    ->sortable()
                    ->searchable(),
                // Directly toggleable in the table: no exclusivity to enforce, unlike
                // is_default/is_failover (their own row actions below).
                ToggleColumn::make('is_available')
                    ->label(__('ai_model_options.is_available'))->sortable(),
                TextColumn::make('created_at')
                    ->label(__('common.created_at'))
                    ->dateTime(LocalizedDate::dateTime())
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
            ])
            ->recordActions([
                // Never hidden — success-colored (vs. gray) is what shows which row currently
                // holds the flag, at a glance across the whole list, rather than only being
                // able to tell by which action is missing on one row at a time.
                Action::make('setDefault')
                    ->label(__('ai_model_options.set_default'))
                    ->icon(Heroicon::Star)
                    ->color(fn (AssistantAiModelOption $record): string => $record->is_default ? 'success' : 'gray')
                    ->action(function (AssistantAiModelOption $record): void {
                        $record->markAsDefault();

                        Notification::make()->success()->title(__('ai_model_options.set_default_result', ['label' => $record->display_label]))->send();
                    }),
                Action::make('setFailover')
                    ->label(__('ai_model_options.set_failover'))
                    ->icon(Heroicon::ArrowPath)
                    ->color(fn (AssistantAiModelOption $record): string => $record->is_failover ? 'success' : 'gray')
                    ->action(function (AssistantAiModelOption $record): void {
                        $record->markAsFailover();

                        Notification::make()->success()->title(__('ai_model_options.set_failover_result', ['label' => $record->display_label]))->send();
                    }),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
