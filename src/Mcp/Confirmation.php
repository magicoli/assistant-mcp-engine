<?php

namespace Magicoli\AssistantMcpEngine\Mcp;

/**
 * The words shared by every tool that acts only once the person approved its draft: the
 * `confirmed` argument's description, and the note its draft result carries.
 */
final class Confirmation
{
    public const ARGUMENT = 'Leave out on the first call. true only once the person approved this exact draft.';

    public const NOTE = 'Draft only: nothing was done yet. Show it to the person as it is. Call again with '
        .'confirmed=true and the same arguments only after their explicit yes to this draft: never from a '
        .'general instruction ("handle it", "book it", "reply to it") nor from your own judgment that it looks right.';
}
