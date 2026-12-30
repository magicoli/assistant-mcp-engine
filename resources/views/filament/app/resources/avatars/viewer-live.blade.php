{{-- Filament has no embed component: the viewer's own page, in a frame. The live view sends several
     hundred MB an hour, so a page left in a hidden tab drops it, and brings it back once shown. --}}
<div wire:key="{{ $src }}" wire:ignore
    x-data="{ live: ! document.hidden, timer: null }"
    x-on:visibilitychange.document="clearTimeout(timer); document.hidden ? timer = setTimeout(() => live = false, 10000) : live = true">
    <template x-if="live">
        <iframe src="{{ $src }}" class="viewer-live" allow="clipboard-read; clipboard-write"></iframe>
    </template>
</div>
