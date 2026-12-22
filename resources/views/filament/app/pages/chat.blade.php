<x-filament-panels::page>
    {{-- text_delta, stream_end and stream_failed go through window.chatStreamBuffer()
    (resources/js/app.js) rather than Livewire's getListeners() (see Chat::getListeners()): the buffer
    is flushed and acknowledged before either end event finalizes the transcript.

    A turn's end never depends on live events alone: a WebSocket that drops or reconnects loses the
    events sent meanwhile, and nothing replays them. While a turn is in flight or not read back yet,
    wire:poll asks the server for the stored turn (Chat::refreshTurn()).

    The page opens on its last exchange and follows new content, unless the person scrolled up to
    read. --}}
    <div
        class="conversation"
        x-data="{
            following: true,
            atEnd() {
                return window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 120;
            },
            toEnd() {
                window.scrollTo({ top: document.documentElement.scrollHeight });
            },
            init() {
                this.toEnd();
                if (document.readyState !== 'complete') {
                    window.addEventListener('load', () => this.toEnd(), { once: true });
                }
                window.addEventListener('scroll', () => { this.following = this.atEnd(); }, { passive: true });
                new MutationObserver(() => { if (this.following) { this.toEnd(); } })
                    .observe(this.$el, { childList: true, subtree: true, characterData: true });
            },
        }"
        x-init="window.chatStreamBuffer(@js($this->getChannelName()), {
            onFlush: (text) => $wire.call('onTextDelta', { delta: text }),
            onStreamEnd: (event) => $wire.call('onStreamEnd', event),
            onStreamFailed: (event) => $wire.call('onStreamFailed', event),
        })"
    >
        @if ($streaming || $syncPending)
            <div wire:poll.10s="refreshTurn" class="turn-sync"></div>
        @endif

        @forelse ($transcript as $entry)
            @php $isUser = $entry['role'] === 'user'; @endphp

            @if ($entry['role'] === 'note')
                <p class="note">{{ $entry['content'] }}</p>

                @continue
            @endif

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

                {{-- .message lays out its children in a row (avatar beside the bubble): this wrapper
                stacks the tool indicator and the bubble as one unit. --}}
                <div class="message-content">
                    {{-- Always rendered, even empty: the #[Renderless] onToolCall() patches a wire:stream
                    target, which must already be in the DOM. --}}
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
