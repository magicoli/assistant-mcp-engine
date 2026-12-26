<?php

namespace Magicoli\AssistantMcpEngine\Filament\Resources\Assistants\Schemas;

use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Magicoli\AssistantMcpEngine\Filament\Concerns\AssistantContextFields;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantRole;

class AssistantForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->inlineLabel()
            ->components([
                SpatieMediaLibraryFileUpload::make('avatar')
                    ->label(__('common.avatar'))
                    ->collection(Assistant::AVATAR_COLLECTION)
                    ->avatar()
                    ->image(),
                TextInput::make('name')
                    ->label(__('assistants.name'))
                    ->required(),
                AssistantContextFields::slug(),
                Select::make('owner_id')
                    ->label(__('assistants.owner'))
                    ->relationship('owner', 'name')
                    ->searchable()
                    ->preload(),
                AssistantContextFields::timezone('options.timezone', 'user'),
                AssistantContextFields::gender('options.gender'),
                AssistantContextFields::about('options.ai.notes'),
                AssistantContextFields::visitorNotes('options.ai.visitor_notes'),
                CheckboxList::make('roles')
                    ->label(__('assistants.roles'))
                    ->helperText(__('assistants.roles_helper'))
                    // Private to their owner: only the assistant owner's and the current user's roles are
                    // offered; anyone else's stay linked, untouched by a save.
                    ->relationship(
                        'roles',
                        'name',
                        modifyQueryUsing: fn (Builder $query, ?Assistant $record): Builder => $query
                            ->whereIn('assistant_roles.owner_user_id', array_filter([$record?->owner_id, auth()->id()]))
                            ->orderBy('assistant_roles.name'),
                    )
                    ->getOptionDescriptionFromRecordUsing(fn (AssistantRole $record): ?string => $record->description)
                    ->bulkToggleable()
                    ->inlineLabel(false)
                    ->columns(2)
                    ->columnSpanFull(),
            ]);
    }
}
