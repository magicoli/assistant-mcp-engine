<?php

namespace Magicoli\AssistantMcpEngine\Filament\App\Resources\Memories\Schemas;

use Filament\Facades\Filament;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;

class MemoryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->inlineLabel(true)
            ->components([
                Section::make(__('memories.identity'))
                    ->aside()
                    ->schema([
                        TextInput::make('name')
                            ->label(__('memories.name'))
                            ->required()
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (Get $get, Set $set, ?string $state): void {
                                if (blank($get('slug'))) {
                                    $set('slug', Str::slug($state ?? ''));
                                }
                            }),
                        TextInput::make('slug')
                            ->label(__('memories.slug'))
                            ->required()
                            ->unique(
                                table: 'assistant_memories',
                                ignoreRecord: true,
                                modifyRuleUsing: function (Unique $rule, Get $get): Unique {
                                    foreach (static::ownerColumns($get('owner_type')) as $column => $value) {
                                        $rule->where($column, $value);
                                    }

                                    return $rule;
                                },
                            ),
                        Select::make('category')
                            ->label(__('memories.category'))
                            ->helperText(__('memories.category_helper'))
                            ->options([
                                'user' => __('memories.category_user'),
                                'topics' => __('memories.category_topics'),
                                'projects' => __('memories.category_projects'),
                                'people' => __('memories.category_people'),
                            ])
                            ->default('topics')
                            ->required(),
                        Toggle::make('is_active')
                            ->label(__('memories.is_active'))
                            ->default(true),
                    ]),
                Section::make(__('memories.ownership'))
                    ->aside()
                    ->schema([
                        Radio::make('owner_type')
                            ->label(__('memories.owner_type'))
                            ->options([
                                'me' => __('memories.owner_type_me'),
                                'assistant' => __('memories.owner_type_assistant'),
                            ])
                            ->default('me')
                            ->live()
                            ->inline()
                            // UX guard only: the mutate hooks of CreateMemory/EditMemory enforce it server-side, re-checking
                            // isAdministeredBy(), since a crafted request could submit owner_type=assistant. Not dehydrated(false):
                            // those hooks read this value from $data.
                            ->visible(fn (): bool => Filament::getTenant()?->isAdministeredBy(auth()->user()) ?? false),
                    ]),
                Section::make(__('memories.content'))
                    ->aside()
                    ->inlineLabel(false)
                    ->schema([
                        Textarea::make('description')
                            ->label(__('memories.description'))
                            ->required()
                            ->autosize()
                            ->helperText(__('memories.description_helper')),
                        Textarea::make('content')
                            ->label(__('memories.content_field'))
                            ->required()
                            ->autosize()
                            ->helperText(__('memories.content_helper')),
                    ]),
            ]);
    }

    /**
     * The owner columns for an owner_type, always in the current assistant: a memory never leaves the
     * assistant it lives in. owner_type=assistant is only trusted when the current user administers that
     * assistant. Shared by the slug's uniqueness rule and the Create/Edit pages' mutate hooks.
     *
     * @return array{owner_user_id: ?int, owner_assistant_id: ?int, assistant_id: ?int}
     */
    public static function ownerColumns(?string $ownerType): array
    {
        $tenant = Filament::getTenant();

        if ($ownerType === 'assistant' && $tenant?->isAdministeredBy(auth()->user())) {
            return ['owner_user_id' => null, 'owner_assistant_id' => $tenant->getKey(), 'assistant_id' => null];
        }

        return ['owner_user_id' => auth()->id(), 'owner_assistant_id' => null, 'assistant_id' => $tenant?->getKey()];
    }
}
