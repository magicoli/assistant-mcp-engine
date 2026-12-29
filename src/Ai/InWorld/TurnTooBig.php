<?php

namespace Magicoli\AssistantMcpEngine\Ai\InWorld;

use RuntimeException;

/** Thrown before a model request once a queued in-world turn holds more memory than 'in_world.queued.memory_mb'. */
final class TurnTooBig extends RuntimeException {}
