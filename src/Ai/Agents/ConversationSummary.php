<?php

namespace Magicoli\AssistantMcpEngine\Ai\Agents;

use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Promptable;

/**
 * Writes the memory of a long conversation's older part, which the assistant reads back in place of
 * those messages (see ConversationCompactor).
 */
final class ConversationSummary implements Agent
{
    use Promptable;

    public function __construct(private readonly ?string $assistantName = null) {}

    public function instructions(): string
    {
        return strtr((string) config('prompts.conversation_summary'), [
            ':assistant_name' => $this->assistantName ?: config('app.name'),
        ]);
    }
}
