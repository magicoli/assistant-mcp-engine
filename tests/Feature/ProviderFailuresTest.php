<?php

use Illuminate\Http\Client\ConnectionException;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Magicoli\AssistantMcpEngine\Support\Ai\ProviderFailures;

test('a provider that could not be reached is logged with the real cause, a timeout or a refused connection', function () {
    $timeout = ProviderConnectionException::forProvider('hetzner', 0, new ConnectionException('cURL error 28: Operation timed out after 60001 milliseconds with 0 bytes received'));

    expect(ProviderFailures::answer($timeout))->toContain('Could not connect to AI provider [hetzner]', 'timed out after 60001 milliseconds')
        ->and(ProviderFailures::answer(new RuntimeException('provider down')))->toBe('provider down');
});
