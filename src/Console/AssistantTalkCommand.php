<?php

namespace Magicoli\AssistantMcpEngine\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Magicoli\AssistantMcpEngine\Models\Assistant;

/**
 * Sets an assistant's Nextcloud Talk webhook bot: its shared secret (read from TALK_BOT_SECRET or
 * asked hidden, never shown), the one Nextcloud user allowed to talk to it, and the app's user it
 * speaks for.
 */
#[Signature('assistant:talk {assistant : Slug of the assistant} {nextcloud-user : Nextcloud user id allowed to talk to it} {user : Email of the user it speaks for}')]
#[Description('Set the Nextcloud Talk bot of an assistant')]
class AssistantTalkCommand extends Command
{
    public function handle(): int
    {
        $assistant = Assistant::firstWhere('slug', $this->argument('assistant'));
        $user = config('auth.providers.users.model')::firstWhere('email', $this->argument('user'));

        if (! $assistant || ! $user) {
            $this->components->error(! $assistant ? "No assistant with slug {$this->argument('assistant')}." : "No user with email {$this->argument('user')}.");

            return self::FAILURE;
        }

        $secret = getenv('TALK_BOT_SECRET') ?: $this->secret('Bot secret');

        if (mb_strlen((string) $secret) < 40) {
            $this->components->error('The secret must be at least 40 characters, as Talk requires.');

            return self::FAILURE;
        }

        $assistant->update([
            'talk_secret' => $secret,
            'options' => [...($assistant->options ?? []), 'talk' => ['actor' => 'users/'.$this->argument('nextcloud-user'), 'user_id' => $user->id]],
        ]);

        $this->components->info("{$assistant->name} now answers {$this->argument('nextcloud-user')} in Nextcloud Talk, as {$user->name}.");

        return self::SUCCESS;
    }
}
