<?php

namespace Magicoli\AssistantMcpEngine\Ai\Tasks;

use RuntimeException;

/** A background task's process holds more than 'tasks.memory_mb': its next model or tool call stops it. */
class TaskTooBig extends RuntimeException {}
