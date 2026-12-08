<?php

namespace Magicoli\AssistantMcpEngine\Console;

use Illuminate\Console\Command;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;

/**
 * Creates the token an avatar's connector posts its messages with: owned by the assistant's owner,
 * good for that avatar's messages route only. The token is printed once, never stored in clear.
 */
class AvatarTokenCommand extends Command
{
    protected $signature = 'assistant:avatar-token {avatar : The avatar id}';

    protected $description = 'Create the connector token of an avatar (printed once)';

    public function handle(): int
    {
        $avatar = AssistantAvatar::find($this->argument('avatar'));

        if (! $avatar || ! $avatar->assistant?->owner) {
            $this->error('No such avatar, or its assistant has no owner.');

            return self::FAILURE;
        }

        $token = $avatar->assistant->owner->createToken(
            "Connector of {$avatar->label}",
            [AssistantAvatar::CONNECTOR_ABILITY, $avatar->connectorAbility()],
        );

        $this->line($token->plainTextToken);

        return self::SUCCESS;
    }
}
