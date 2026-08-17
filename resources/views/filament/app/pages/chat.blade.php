<x-filament-panels::page>
    {{-- text_delta is buffered client-side (window.chatStreamBuffer(), resources/js/app.js)
    instead of going through Livewire's own getListeners() like every other stream event — see
    Chat::getListeners()'s own docblock for why: one Livewire round trip per raw token blew
    through Livewire's per-request method-call limit. stream_end/stream_failed are wired
    through the same helper rather than getListeners() too, so the buffer is flushed and
    server-acknowledged before either one finalizes the transcript — see the same docblock.

    Stuck-spinner guard: a dropped WebSocket (Reverb restart, network blip) fires no
    stream_failed event on its own — armWatchdog() clears `streaming` client-side after a wait
    with no activity at all. It's rearmed on every event the turn produces (chatStreamBuffer's
    onActivity), not just once when streaming starts: a fixed one-shot delay couldn't tell "still
    generating, just slow" from "connection actually dropped", and a free/rate-limited provider
    routinely takes well over a minute for a turn that's progressing completely normally. --}}
    <div
        class="conversation"
        x-data="{
            watchdog: null,
            armWatchdog() {
                clearTimeout(this.watchdog);
                if ($wire.streaming) {
                    this.watchdog = setTimeout(() => { if ($wire.streaming) { $wire.timedOut(); } }, 90000);
                }
            },
        }"
        x-init="window.chatStreamBuffer(@js($this->getChannelName()), {
            onFlush: (text) => $wire.call('onTextDelta', { delta: text }),
            onStreamEnd: (event) => $wire.call('onStreamEnd', event),
            onStreamFailed: (event) => $wire.call('onStreamFailed', event),
            onActivity: () => armWatchdog(),
        })"
        x-effect="armWatchdog()"
    >
        @forelse ($transcript as $entry)
            @php $isUser = $entry['role'] === 'user'; @endphp

            <div @class(['message', 'message-own' => $isUser])>
                <div class="identity">
                    <x-filament::avatar
                        :src="$isUser ? $this->getUserAvatarUrl() : $this->getAssistantAvatarUrl()"
                        :alt="$isUser ? $this->getUserName() : $this->getAssistantName()"
                    />

                    <span class="avatar-name">
                        {{ $isUser ? $this->getUserName() : $this->getAssistantName() }}
                    </span>
                </div>

                <div class="fi-prose bubble">
                    {{ \Filament\Support\Markdown::block($entry['content']) }}
                </div>
            </div>
        @empty
            @if (! $streaming)
                <p class="note">{{ __('chat.empty') }}</p>
            @endif
        @endforelse

        @if ($streaming)
            <div class="message">
                <div class="identity">
                    <x-filament::avatar :src="$this->getAssistantAvatarUrl()" :alt="$this->getAssistantName()" />
                    <span class="avatar-name">{{ $this->getAssistantName() }}</span>
                </div>

                {{-- .message lays out its own children in a row (avatar beside the bubble) —
                this wrapper keeps the tool indicator and the bubble stacked as a single unit
                instead of becoming a third item in that same row, which pushed the bubble
                further right for as long as any tool indicator was showing. --}}
                <div class="message-content">
                    {{-- Always rendered, even empty — #[Renderless] onToolCall() can only
                    patch a wire:stream target that already exists in the DOM; a conditionally
                    absent div here would give it nothing to patch on the very first call. --}}
                    <div wire:stream="tool-indicator" class="tool-indicator">
                        @include('filament.app.pages.chat.tool-indicator')
                    </div>

                    <div wire:stream="assistant-message" class="fi-prose bubble">
                        @if ($pendingText !== '')
                            {{ \Filament\Support\Markdown::block($pendingText) }}
                        @else
                            <span class="thinking-indicator" role="status" aria-label="{{ __('chat.thinking') }}">
                                <span class="dot"></span><span class="dot"></span><span class="dot"></span>
                            </span>
                        @endif
                    </div>
                </div>
            </div>
        @endif
    </div>

    <p class="note">
        {{ __('chat.provider', ['provider' => $this->getProviderLabel(), 'model' => $this->getModel()]) }}
    </p>

    {{ $this->form }}
</x-filament-panels::page>
