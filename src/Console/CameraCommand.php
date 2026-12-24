<?php

namespace Magicoli\AssistantMcpEngine\Console;

use Illuminate\Console\Command;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantCamera;

/**
 * Creates a shared camera (or finds it by name for its owner), links the assistants that use it, and
 * prints a new token for its viewer's announcement. The token is printed once, never stored in clear.
 */
class CameraCommand extends Command
{
    protected $signature = 'assistant:camera {name : The camera name} {--owner= : The owner user id} {--assistant=* : Slugs of the assistants that use it}';

    protected $description = 'Create a shared camera and its announce token (printed once)';

    public function handle(): int
    {
        $owner = config('auth.providers.users.model')::find($this->option('owner'));
        $assistants = Assistant::query()->whereIn('slug', (array) $this->option('assistant'))->pluck('id');

        if (! $owner || $assistants->count() !== count((array) $this->option('assistant'))) {
            $this->error('No such owner, or an unknown assistant slug.');

            return self::FAILURE;
        }

        $camera = AssistantCamera::query()->firstOrCreate(['owner_id' => $owner->getKey(), 'name' => $this->argument('name')]);
        $camera->assistants()->syncWithoutDetaching($assistants);

        $this->line($owner->createToken("Camera {$camera->name}", [$camera->announceAbility()])->plainTextToken);

        return self::SUCCESS;
    }
}
