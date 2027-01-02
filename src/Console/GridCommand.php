<?php

namespace Magicoli\AssistantMcpEngine\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Magicoli\AssistantMcpEngine\Models\AssistantGrid;
use Throwable;

/**
 * Connects to the do-not-follow list of a grid, which declared this app first and gave its key and its secret
 * (read from GRID_KEY and GRID_SECRET or asked hidden, never shown). The list is read at once. Without --url,
 * an existing one is read again.
 */
#[Signature('assistant:grid {grid : Name of the grid in its API} {--url= : Address of its API (https://grid.example.org/api)} {--login-uri= : Login address of the grid, as its avatars have it} {--remove : Leave the grid}')]
#[Description('Share the do-not-follow list of an OpenSim grid')]
class GridCommand extends Command
{
    public function handle(): int
    {
        $grid = AssistantGrid::query()->firstOrNew(['slug' => $this->argument('grid')]);

        if ($this->option('remove')) {
            $grid->exists && $grid->delete();
            $this->components->info("{$grid->slug} is not connected any more. The people it had on its list stay ignored.");

            return self::SUCCESS;
        }

        if ($this->option('url') || ! $grid->exists) {
            $url = (string) $this->option('url');
            $login = (string) $this->option('login-uri') ?: (string) $grid->login_uri;

            if (! $this->safe($url) || AssistantGrid::home($login) === '') {
                $this->components->error('Give --url (https, or http on this machine or its private network) and --login-uri.');

                return self::FAILURE;
            }

            $key = getenv('GRID_KEY') ?: $this->secret('Key');
            $secret = getenv('GRID_SECRET') ?: $this->secret('Secret');

            if (blank($key) || ! str_starts_with((string) $secret, 'whsec_')) {
                $this->components->error('The key and the secret (whsec_…) are the ones the grid gave when it declared this app.');

                return self::FAILURE;
            }

            $grid->fill(['url' => $url, 'login_uri' => $login, 'key' => $key, 'secret' => $secret, 'last_event' => null, 'last_event_at' => null])->save();
        }

        try {
            $grid->sync();
        } catch (Throwable $exception) {
            $this->components->error("{$grid->slug} is saved, but its list could not be read: {$exception->getMessage()}");

            return self::FAILURE;
        }

        $this->components->info("{$grid->slug} is connected. It sends its notices to ".route('assistant-mcp-engine.grids.notices', $grid->slug));

        return self::SUCCESS;
    }

    /** The key is not sent in clear over the internet. */
    private function safe(string $url): bool
    {
        $host = trim((string) parse_url($url, PHP_URL_HOST), '[]');

        return match (parse_url($url, PHP_URL_SCHEME)) {
            'https' => $host !== '',
            'http' => $host === 'localhost' || (filter_var($host, FILTER_VALIDATE_IP) && ! filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)),
            default => false,
        };
    }
}
