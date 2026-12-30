<?php

namespace Magicoli\AssistantMcpEngine\Support\Ai;

use Magicoli\AssistantMcpEngine\Ai\Agents\PersonalAssistant;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantChat;

/**
 * One chat turn of a person with an assistant, set up the one way every chat channel shares (the web chat,
 * a chat app): the assistant's row limits, the model chain with its failover, web fetch on the links the
 * person gave, and, in the main thread, its compaction and summary. The caller runs $agent with $providers.
 */
final class ChatTurn
{
    /**
     * @param  array<string, ?string>  $providers
     */
    private function __construct(
        public readonly PersonalAssistant $agent,
        public readonly array $providers,
        public readonly AssistantChat $chat,
    ) {}

    /**
     * @param  ?string  $conversationId  the conversation to continue, owned by the person's thread with the assistant
     *                                   (checked by the caller), or null for a new one
     * @param  array{0: ?string, 1: ?string}|null  $chosen  a provider and model the person picked, else the cascade's
     */
    public static function prepare(AssistantUser $user, Assistant $assistant, ?string $conversationId, string $message, ?array $chosen = null, ModelScope $scope = ModelScope::Chat): self
    {
        $chat = AssistantChat::between($user, $assistant);
        $limits = ResolveAiModel::limits($assistant, $scope);
        $providers = ResolveAiModel::chain($user, $assistant, $chosen ?? ResolveAiModel::default($user, $assistant, $scope), $scope);

        $agent = (new PersonalAssistant($user, $assistant))->withRowLimits($limits)
            ->continueOrStart($conversationId, as: $chat)
            ->allowWebFetch($message, array_keys($providers));

        // A turn of the main thread, or the very first conversation, which becomes it.
        $main = $chat->mainConversationId();

        if ($conversationId === $main) {
            ConversationCompactor::compact($chat, $main, ResolveAiModel::summary($providers, $user, $assistant, $scope), $assistant, $limits['input']);
            $agent->inMainThread($chat->summary, $chat->summarized_until);
        }

        return new self($agent, $providers, $chat);
    }
}
