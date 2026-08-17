{{-- Shared by chat.blade.php's own initial render and Chat::onToolCall()'s $this->stream()
patch (that one's #[Renderless], so it has to build this same markup itself in PHP rather
than relying on the next normal render). --}}
@foreach ($activeToolCalls as $call)
    <span class="tool-chip">{{ __('chat.using_tool', ['tool' => $call['name']]) }}</span>
@endforeach
