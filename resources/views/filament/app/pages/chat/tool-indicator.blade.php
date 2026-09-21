{{-- Shared by chat.blade.php's initial render and the $this->stream() patch of Chat::onToolCall(). --}}
@foreach ($activeToolCalls as $call)
    <span class="tool-chip">{{ __('chat.using_tool', ['tool' => $call['name']]) }}</span>
@endforeach
