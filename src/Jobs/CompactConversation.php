<?php

namespace Magicoli\AssistantMcpEngine\Jobs;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Queue\Queueable;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Support\Ai\ConversationCompactor;

/**
 * Summarises a long in-world conversation after a turn, off the connector's request, so the next turn
 * starts from the summary. One at a time per holder.
 */
class CompactConversation implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    /**
     * @param  array<string, ?string>  $providers  provider => model
     */
    public function __construct(
        public Model $holder,
        public string $conversationId,
        public array $providers,
        public ?Assistant $assistant = null,
        public ?int $inputLimit = null,
    ) {}

    public function uniqueId(): string
    {
        return $this->holder->getMorphClass().':'.$this->holder->getKey();
    }

    public function handle(): void
    {
        ConversationCompactor::compact($this->holder->refresh(), $this->conversationId, $this->providers, $this->assistant, $this->inputLimit);
    }
}
