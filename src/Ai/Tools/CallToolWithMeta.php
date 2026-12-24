<?php

namespace Magicoli\AssistantMcpEngine\Ai\Tools;

use Laravel\Mcp\Client\Methods\Tools\CallTool;
use Laravel\Mcp\Support\MirroredParameters;

/** A tools/call carrying request metadata (`_meta`), which the model never writes. */
class CallToolWithMeta extends CallTool
{
    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $meta
     */
    public function __construct(string $name, array $arguments, protected array $meta, ?MirroredParameters $mirroredParameters = null)
    {
        parent::__construct($name, $arguments, $mirroredParameters);
    }

    /** @return array<string, mixed> */
    public function params(): array
    {
        // An array: the protocol merges its own keys into it on the 2026 handshake.
        return [...parent::params(), '_meta' => $this->meta];
    }
}
