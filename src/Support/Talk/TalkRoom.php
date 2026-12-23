<?php

namespace Magicoli\AssistantMcpEngine\Support\Talk;

/**
 * The Nextcloud Talk conversation a turn answers, bound in the container for that turn only.
 */
final class TalkRoom
{
    public function __construct(public readonly string $token) {}
}
