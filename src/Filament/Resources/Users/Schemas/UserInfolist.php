<?php

namespace Magicoli\AssistantMcpEngine\Filament\Resources\Users\Schemas;

use Magicoli\AssistantMcpEngine\Support\LocalizedDate;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class UserInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('filament-edit-profile::default.profile_information'))
                    ->contained(false)
                    ->inlineLabel(true)
                    ->aside()
                    ->schema([
                        ImageEntry::make('avatar_url')
                            ->label(__('common.avatar'))
                            ->disk(config('filament-edit-profile.disk', 'public'))
                            ->circular(),
                        TextEntry::make('name')
                            ->label(__('filament-edit-profile::default.name')),
                        TextEntry::make('email')
                            ->label(__('filament-edit-profile::default.email')),
                        IconEntry::make('is_admin')
                            ->label(__('users.is_admin'))
                            ->trueIcon('ri-checkbox-circle-fill')
                            ->boolean(),
                    ]),
                Section::make(__('users.personal_info_title'))
                    ->aside()
                    ->contained(false)
                    ->columns(2)
                    ->schema([
                        TextEntry::make('locale')
                            ->label(__('filament-edit-profile::default.locale')),
                        TextEntry::make('options.timezone')
                            ->label(__('common.timezone')),
                        TextEntry::make('options.ai.notes')
                            ->label(__('assistants.notes'))
                            ->columnSpanFull(),
                    ]),
                Section::make(__('common.dates'))
                    ->aside()
                    ->contained(false)
                    ->inlineLabel(true)
                    ->schema([
                        TextEntry::make('created_at')
                            ->label(__('common.created_at'))
                            ->dateTime(LocalizedDate::dateTime()),
                        TextEntry::make('updated_at')
                            ->label(__('common.updated_at'))
                            ->dateTime(LocalizedDate::dateTime()),
                        TextEntry::make('email_verified_at')
                            ->label(__('users.email_verified_at'))
                            ->dateTime(LocalizedDate::dateTime()),
                    ]),
                Section::make(__('users.custom_fields'))
                    ->aside()
                    ->contained(false)
                    ->schema([
                        KeyValueEntry::make('custom_fields')
                            ->inlineLabel(false)
                            ->hiddenLabel(),
                    ]),
            ]);
    }
}
