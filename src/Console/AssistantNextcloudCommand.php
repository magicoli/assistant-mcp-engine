<?php

namespace Magicoli\AssistantMcpEngine\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Magicoli\AssistantMcpEngine\Models\Assistant;

/**
 * Sets the Nextcloud account of an assistant's file space. The app password is asked
 * hidden, or read from NEXTCLOUD_APP_PASSWORD (like occ's --password-from-env), so it
 * never appears on a command line or in the output.
 */
#[Signature('assistant:nextcloud {assistant : Slug of the assistant} {login : Nextcloud login of its account}')]
#[Description('Set the Nextcloud account of an assistant\'s files')]
class AssistantNextcloudCommand extends Command
{
    public function handle(): int
    {
        $assistant = Assistant::firstWhere('slug', $this->argument('assistant'));

        if (! $assistant) {
            $this->components->error("No assistant with slug {$this->argument('assistant')}.");

            return self::FAILURE;
        }

        $password = getenv('NEXTCLOUD_APP_PASSWORD') ?: $this->secret('App password');

        if (blank($password)) {
            $this->components->error('No app password given.');

            return self::FAILURE;
        }

        $assistant->update(['nextcloud_login' => $this->argument('login'), 'nextcloud_password' => $password]);

        $this->components->info("{$assistant->name} now keeps its files in the Nextcloud account {$this->argument('login')}.");

        return self::SUCCESS;
    }
}
