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
                                table: 'memories',
                                ignoreRecord: true,
                                modifyRuleUsing: function (Unique $rule, Get $get): Unique {
                                    [$ownerUserId, $ownerAssistantId] = static::resolveOwnerIds($get);

                                    return $rule
                                        ->where('owner_user_id', $ownerUserId)
                                        ->where('owner_assistant_id', $ownerAssistantId);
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
                        Select::make('assistant_id')
                            ->label(__('memories.scope'))
                            ->helperText(__('memories.scope_helper'))
                            ->options(fn (): array => auth()->user()->teams->pluck('name', 'id')->all())
                            ->visible(fn (Get $get): bool => ($get('owner_type') ?? 'me') === 'me')
                            ->placeholder(__('memories.scope_all_assistants')),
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
     * The owner_type to owner_user_id/owner_assistant_id resolution shared with the Create/Edit pages'
     * mutate hooks (via resolveOwnerIdsFromData()), so the slug's uniqueness check runs against the owner
     * the record will be saved under. owner_type=assistant is only trusted when the current user
     * administers the tenant.
     *
     * @return array{0: ?int, 1: ?int} [owner_user_id, owner_assistant_id]
     */
    public static function resolveOwnerIds(Get $get): array
    {
        return static::resolveOwnerIdsForType($get('owner_type'));
    }

    /**
     * Same resolution as resolveOwnerIds(), for the mutate hooks of CreateMemory/EditMemory, which read
     * owner_type from a plain $data array.
     *
     * $existingOwnerAssistantId is for EditMemory: an admin editing a memory of another assistant keeps
     * it instead of having it reassigned to the current tenant. Only a new record, or a user-owned to
     * assistant-owned conversion, falls back to the current tenant.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: ?int, 1: ?int} [owner_user_id, owner_assistant_id]
     */
    public static function resolveOwnerIdsFromData(array $data, ?int $existingOwnerAssistantId = null): array
    {
        return static::resolveOwnerIdsForType($data['owner_type'] ?? null, $existingOwnerAssistantId);
    }

    /**
     * @return array{0: ?int, 1: ?int} [owner_user_id, owner_assistant_id]
     */
    private static function resolveOwnerIdsForType(?string $ownerType, ?int $existingOwnerAssistantId = null): array
    {
        $tenant = Filament::getTenant();
        $canAdminister = $tenant?->isAdministeredBy(auth()->user()) ?? false;

        if ($canAdminister && $ownerType === 'assistant') {
            return [null, $existingOwnerAssistantId ?? $tenant->getKey()];
        }

        return [auth()->id(), null];
    }
}
