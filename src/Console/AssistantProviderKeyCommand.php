<?php

namespace Magicoli\AssistantMcpEngine\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Support\AiProviderOptions;

/**
 * Sets an assistant's own key for an AI provider, used instead of the server's one. The key is read
 * from standard input when piped (`pass show … | php artisan assistant:provider-key …`), else asked
 * hidden, and never shown.
 */
#[Signature('assistant:provider-key {assistant : Slug of the assistant} {provider : Provider of config/ai.php, hetzner for example} {--forget : Remove the key}')]
#[Description("Set an assistant's own AI provider key")]
class AssistantProviderKeyCommand extends Command
{
    public function handle(): int
    {
        $assistant = Assistant::firstWhere('slug', $this->argument('assistant'));
        $provider = (string) $this->argument('provider');

        if (! $assistant || ! array_key_exists($provider, AiProviderOptions::labels())) {
            $this->components->error(! $assistant ? "No assistant with slug {$this->argument('assistant')}." : "No text provider named {$provider}.");

            return self::FAILURE;
        }

        $keys = $assistant->provider_keys ?? [];

        if ($this->option('forget')) {
            unset($keys[$provider]);
            $assistant->update(['provider_keys' => $keys ?: null]);
            $this->components->info("{$assistant->name} no longer has its own {$provider} key.");

            return self::SUCCESS;
        }

        $key = trim((string) ($this->input->isInteractive() ? $this->secret('Key') : stream_get_line(STDIN, 4096, "\n")));

        if ($key === '') {
            $this->components->error('No key given.');

            return self::FAILURE;
        }

        $assistant->update(['provider_keys' => [...$keys, $provider => $key]]);
        $this->components->info("{$assistant->name} now uses its own {$provider} key.");

        return self::SUCCESS;
    }
}
