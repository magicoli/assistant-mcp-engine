@php
    $groups = $this->groups;
@endphp

<x-filament-widgets::widget>
    <x-filament::section
        class="tools-widget"
        icon="ri-apps-ai-line"
        :heading="__('tools.widget.name')"
    >
        <x-slot name="description">
            {{ $this->description }}
        </x-slot>

        @if ($groups ?? false)
        <div class="tools-groups list grid gap-4">
            @foreach ($groups as $entry)
                <div class="tools-group">
                    <h3 class="tools-group-label">{{ $entry['group']->label() }}</h3>

                    @if ($requirement = $entry['group']->requirement())
                        <p class="tools-group-requirement note">{{ $requirement }}</p>
                    @endif

                    @if ($entry['active'])
                        <dl class="tools-list">
                            @foreach ($entry['tools'] as $tool)
                                <dt>{{ $tool->label() }} <code>{{ $tool->name() }}</code></dt>
                                <dd>{{ $tool->summary() }}</dd>
                            @endforeach
                        </dl>
                    @else
                        <p class="tools-group-unavailable">
                            {{ $entry['reason'] }}

                            @if ($url = $entry['group']->configUrl())
                                <a href="{{ $url }}">{{ __('tools.groups.configure_link') }}</a>
                            @endif
                        </p>
                    @endif
                </div>
            @endforeach
        </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
