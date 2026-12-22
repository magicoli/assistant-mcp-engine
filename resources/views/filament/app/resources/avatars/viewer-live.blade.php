{{-- Filament has no embed component: the viewer's own page, in a frame. --}}
<iframe src="{{ $src }}" class="viewer-live" allow="clipboard-read; clipboard-write" wire:key="{{ $src }}"></iframe>
