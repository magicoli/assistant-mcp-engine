<?php

namespace Magicoli\AssistantMcpEngine\Ai\InWorld;

use RuntimeException;

/** Thrown before a model request once an in-world turn has used its time. */
final class OutOfTime extends RuntimeException {}
