<?php

namespace Magicoli\AssistantMcpEngine\Filament\Resources\Assistants\Schemas;

use Magicoli\AssistantMcpEngine\Filament\Concerns\AiProviderModelFields;
use Magicoli\AssistantMcpEngine\Filament\Concerns\AssistantContextFields;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantSkill;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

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
                ...AiProviderModelFields::make(
                    'options.ai.default',
                    'options.ai.model',
                    'options.ai.models',
                    __('assistants.profile.ai_provider_helper'),
                    'user',
                ),
                AssistantContextFields::timezone('options.timezone', 'user'),
                AssistantContextFields::notes('options.ai.notes'),
                CheckboxList::make('enabledSkills')
                    ->label(__('assistants.skills'))
                    ->helperText(__('assistants.skills_helper'))
                    // Private to their owner: only the assistant owner's and the current user's
                    // skills are offered; anyone else's stay linked, untouched by a save.
                    ->relationship(
                        'enabledSkills',
                        'name',
                        modifyQueryUsing: fn (Builder $query, ?Assistant $record): Builder => $query
                            ->whereIn('assistant_skills.owner_user_id', array_filter([$record?->owner_id, auth()->id()]))
                            ->orderBy('assistant_skills.name'),
                    )
                    ->getOptionLabelFromRecordUsing(fn (AssistantSkill $record): string => $record->is_active ? $record->name : "{$record->name} (".__('skills.inactive').')')
                    ->getOptionDescriptionFromRecordUsing(fn (AssistantSkill $record): string => $record->description)
                    ->bulkToggleable()
                    ->inlineLabel(false)
                    ->columns(2)
                    ->columnSpanFull(),
            ]);
    }
}
