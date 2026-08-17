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
 * The user's own cross-assistant default provider — see settings()/User::option(). Its own
 * section, the plugin's own custom-component mechanism (Edit Profile has no stock field for
 * this): App\Filament\Concerns\HasSharedPanelConfig registers it via customProfileComponents().
 *
 * Deliberately flat under App\Livewire, not App\Livewire\Profile: Livewire auto-discovers
 * every class under its configured namespace root and registers it under a name derived from
 * that namespace path, regardless of BaseProfileForm's own manual getName()/render() — a class
 * nested one level deeper picks up a SECOND, conflicting registration. The component then
 * renders fine once, but any second request against the same instance ("Invalid Livewire
 * snapshot structure") fails, because the two names disagree on which one is authoritative.
 * Reproduced and confirmed empirically; if a nested custom profile component is ever needed
 * again (as the old AvatarForm was), keep it flat here too rather than re-nesting.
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
                        // Timezone, gender and notes aren't AI-provider settings — they're what the
                        // assistant is told about the person it's talking to (see
                        // App\Support\InstructionsBuilder), grouped here rather than moved out of this
                        // component entirely: see twt-23/twt-24's own resolution for why.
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
