<x-filament::section aside>
    <x-slot name="heading">
        {{ __('oauth.connected_apps.section_title') }}
    </x-slot>
    <x-slot name="description">
        {{ __('oauth.connected_apps.section_description') }}
    </x-slot>

    {{ $this->table }}
</x-filament::section>
