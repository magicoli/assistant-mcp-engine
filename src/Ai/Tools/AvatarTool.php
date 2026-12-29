<?php

namespace Magicoli\AssistantMcpEngine\Ai\Tools;

/**
 * A connector tool of an avatar: the connector's own name, or a per-avatar prefix and the avatar's
 * label when an assistant has several avatars, so each tool says which avatar it drives.
 *
 * A call carries the links the assistant's owner gave in the conversation (see OwnerLinks), as request
 * metadata the model never writes: the connector opens them like the links its handler writes in-world.
 * It also carries the assistant's always-allowed websites, which the connector opens like its own sites.
 */
class AvatarTool extends McpServerTool
{
    /** The request metadata key of the owner's links. */
    public const HANDLER_URLS = 'pamcp/handler_urls';

    /**
     * The request metadata key of the assistant's always-allowed websites (subdomains included). The whole list
     * goes with every call, empty too: the connector keeps the last one it got.
     */
    public const ALLOWED_SITES = 'pamcp/allowed_sites';

    /** The request metadata key of the background task a call is made for (see RunAssistantTask). */
    public const TASK = 'pamcp/task';

    /**
     * @param  list<string>  $handlerUrls
     * @param  list<string>  $allowedSites
     */
    public function __construct(
        object $tool,
        string $prefix = '',
        protected ?string $avatarLabel = null,
        protected ?ConnectorClient $client = null,
        protected array $handlerUrls = [],
        protected array $allowedSites = [],
    ) {
        parent::__construct($tool, $prefix);
    }

    public function description(): string
    {
        $description = parent::description();

        return $this->avatarLabel ? "[{$this->avatarLabel}] {$description}" : $description;
    }

    /** @param  array<string, mixed>  $arguments */
    protected function callTool(array $arguments): object
    {
        $meta = [
            ...array_filter([
                self::HANDLER_URLS => $this->handlerUrls ?: null,
                // A background task talks to the person who asked with these tools: it has no reply of its own.
                self::TASK => app()->bound(self::TASK) ? app(self::TASK) : null,
            ]),
            self::ALLOWED_SITES => $this->allowedSites,
        ];

        return $this->client && $meta !== []
            ? $this->client->callToolWithMeta($this->tool, $arguments, $meta)
            : parent::callTool($arguments);
    }
}
