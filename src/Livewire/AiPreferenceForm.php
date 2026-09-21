<?php

namespace Magicoli\AssistantMcpEngine\Livewire;

use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Illuminate\Support\Arr;
use Joaopaulolndev\FilamentEditProfile\Concerns\HasUser;
use Joaopaulolndev\FilamentEditProfile\Livewire\BaseProfileForm;
use Magicoli\AssistantMcpEngine\Filament\Concerns\AiProviderModelFields;
use Magicoli\AssistantMcpEngine\Filament\Concerns\AssistantContextFields;

/**
 * The user's cross-assistant default provider, registered through HasSharedPanelConfig's
 * customProfileComponents() since Edit Profile has no stock field for it. Kept flat in this
 * namespace: Livewire registers every class under its root, so a class nested deeper gets a second,
 * conflicting registration ("Invalid Livewire snapshot structure").
 */
class AiPreferenceForm extends BaseProfileForm
{
    use HasUser;

    protected string $view = 'profile.ai-preference-form';

    public ?array $data = [];

    protected static int $sort = 20;

    public function mount(): void
    {
        $this->user = $this->getUser();

        $this->form->fill([
            'ai_default' => $this->user->option('ai.default'),
            'ai_model' => $this->user->option('ai.model'),
            'ai_models' => $this->user->option('ai.models') ?? [],
            'ai_notes' => $this->user->option('ai.notes'),
            'timezone' => $this->user->option('timezone'),
            'gender' => $this->user->option('gender'),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('common.ai_provider'))
                    ->aside()
                    ->description(__('users.ai_provider_helper'))
                    ->schema([
                        ...AiProviderModelFields::make(
                            'ai_default',
                            'ai_model',
                            'ai_models',
                            inheritsFrom: 'app',
                        ),
                        // Timezone, gender and notes are what the assistant is told about the person (see
                        // App\Support\InstructionsBuilder), kept in this component.
                        Section::make(__('users.personal_info_title'))
                            ->contained(false)
                            ->collapsible(true)
                            ->columns(2)
                            ->description(__('users.personal_info_helper'))
                            ->schema([
                                AssistantContextFields::timezone('timezone', 'app'),
                                Select::make('gender')
                                    ->label(__('users.gender'))
                                    ->options([
                                        'male' => __('users.gender_male'),
                                        'female' => __('users.gender_female'),
                                        'other' => __('users.gender_other'),
                                    ])
                                    ->placeholder(__('users.gender_placeholder'))
                                    ->native(false),
                                AssistantContextFields::notes('ai_notes')
                                    ->columnSpan(2)->autosize(),
                            ]),
                    ]),
            ])
            ->statePath('data');
    }

    public function updateAiPreference(): void
    {
        try {
            $state = $this->form->getState();
            $options = $this->user->options ?? [];

            if (filled($state['ai_default'] ?? null)) {
                $options['ai']['default'] = $state['ai_default'];
                $options['ai']['models'] = $state['ai_models'] ?? [];

                filled($state['ai_model'] ?? null)
                    ? $options['ai']['model'] = $state['ai_model']
                    : Arr::forget($options, 'ai.model');
            } else {
                Arr::forget($options, ['ai.default', 'ai.model', 'ai.models']);
            }

            // Independent of the provider default above: clearing it shouldn't wipe notes, and
            // vice versa — the two are unrelated except for sharing the same options['ai'] bag.
            filled($state['ai_notes'] ?? null)
                ? $options['ai']['notes'] = $state['ai_notes']
                : Arr::forget($options, 'ai.notes');

            if (($options['ai'] ?? []) === []) {
                Arr::forget($options, 'ai');
            }

            filled($state['timezone'] ?? null)
                ? $options['timezone'] = $state['timezone']
                : Arr::forget($options, 'timezone');

            filled($state['gender'] ?? null)
                ? $options['gender'] = $state['gender']
                : Arr::forget($options, 'gender');

            $this->user->update(['options' => $options]);
        } catch (Halt) {
            return;
        }

        Notification::make()
            ->success()
            ->title(__('filament-edit-profile::default.saved_successfully'))
            ->send();
    }
}
