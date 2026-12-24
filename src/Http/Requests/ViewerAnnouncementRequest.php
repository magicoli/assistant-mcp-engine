<?php

namespace Magicoli\AssistantMcpEngine\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * What a viewer says when it announces itself, wherever it runs. `live` is the host:port of its live
 * view (noVNC, last pictures), `door` the host:port of its HUD door, both on a host of
 * config('assistant-mcp-engine.eyes.hosts').
 */
class ViewerAnnouncementRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['nullable', 'string', 'max:100'],
            'self' => ['boolean'],
            'live' => ['required', 'string', $this->address()],
            'door' => ['nullable', 'string', $this->address()],
            'commands' => ['array'],
        ];
    }

    /** A host:port on one of the allowed hosts, nothing more. */
    private function address(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $hosts = (array) config('assistant-mcp-engine.eyes.hosts');

            if (! is_string($value) || ! preg_match('/^([A-Za-z0-9.-]+):(\d{1,5})$/', $value, $match) || ! in_array($match[1], $hosts, true) || (int) $match[2] > 65535) {
                $fail(__('avatars.viewer.address', ['hosts' => implode(', ', $hosts)]));
            }
        };
    }
}
