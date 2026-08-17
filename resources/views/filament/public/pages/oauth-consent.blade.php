<p>{{ __('oauth.authorize.scopes_intro', ['client' => $clientName]) }}</p>

<ul class="list-inside list-disc">
    @foreach ($scopes as $scope)
        <li>{{ $scope['description'] }}</li>
    @endforeach
</ul>

<div class="flex items-center gap-3 mt-4">
    <form method="post" action="{{ route('passport.authorizations.approve') }}">
        @csrf
        <input type="hidden" name="state" value="{{ $state }}">
        <input type="hidden" name="client_id" value="{{ $clientId }}">
        <input type="hidden" name="auth_token" value="{{ $authToken }}">
        <x-filament::button tag="button" type="submit" color="primary">
            {{ __('oauth.authorize.approve') }}
        </x-filament::button>
    </form>

    <form method="post" action="{{ route('passport.authorizations.deny') }}">
        @csrf
        @method('DELETE')
        <input type="hidden" name="state" value="{{ $state }}">
        <input type="hidden" name="client_id" value="{{ $clientId }}">
        <input type="hidden" name="auth_token" value="{{ $authToken }}">
        <x-filament::button tag="button" type="submit" color="gray">
            {{ __('oauth.authorize.deny') }}
        </x-filament::button>
    </form>
</div>
