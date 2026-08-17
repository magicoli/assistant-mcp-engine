@php
    $assistant = $this->getAssistant();
@endphp

<x-filament-widgets::widget>
    <x-filament::section
        class="connect-chat-client"
        :icon="\Filament\Facades\Filament::getTenantAvatarUrl($assistant)"
        icon-size="2xl"
        :heading="$assistant->name"
    >
        <x-filament::section :contained="false" collapsible>
            <x-slot name="heading">
                {{ __('assistants.instructions.title') }}
            </x-slot>

            <x-slot name="description">
                {{ __('assistants.instructions.description') }}
            </x-slot>

            <p class="instructions">
                {{ __('assistants.instructions.copy_url') }}
            </p>

            <code class="copyable-url">
                {{ $assistant->oauthUrl() }}
            </code>

            <dl>
                @foreach (\Magicoli\AssistantMcpEngine\Models\Assistant::connectClients() as $client)
                    <dt>{{ $client['client'] }}</dt>
                    <dd>
                        <a
                            href="{{ $client['url'] }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="settings-link"
                        >
                        {{ $client['steps'] }}
                        </a>
                    </dd>
                    @if ($client['note'] ?? false)
                        <dd class="note">
                            {{ $client['note'] }}
                        </dd>
                    @endif
                @endforeach
            </dl>
        </x-filament::section>
    </x-filament::section>
</x-filament-widgets::widget>
