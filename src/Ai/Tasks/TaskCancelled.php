<?php

namespace Magicoli\AssistantMcpEngine\Ai\Tasks;

use RuntimeException;

/** A background task was cancelled while it ran: its next model or tool call stops it. */
class TaskCancelled extends RuntimeException {}
