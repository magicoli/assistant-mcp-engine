<?php

namespace Magicoli\AssistantMcpEngine\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;
use Magicoli\AssistantMcpEngine\Models\AssistantIgnoredPerson;
use Throwable;

/**
 * Gives every avatar's connector the list of ignored people at once, one job per avatar, and the person whose
 * recent lines it forgets, if any. A connector that does not answer is asked again for a while; it also reads
 * the list with its tools every few minutes (see AvatarToolsController).
 */
class ShareIgnoredPeople implements ShouldQueue
{
    use Queueable;

    /** The connector tool that takes the list; never shown to the model (see AvatarTools). */
    public const TOOL = 'pamcp_ignored_people';

    public int $tries = 5;

    /** @param array{id: string, name: string}|null $forgotten */
    public function __construct(public ?array $forgotten = null, public ?int $avatarId = null) {}

    public function handle(): void
    {
        if ($this->avatarId === null) {
            AssistantAvatar::query()->where('enabled', true)->whereNotNull('connector_url')->pluck('id')
                ->each(fn (int $id) => self::dispatch($this->forgotten, $id));

            return;
        }

        try {
            $avatar = AssistantAvatar::find($this->avatarId);
            $avatar?->mcpClient()->callTool(self::TOOL, [
                'people' => AssistantIgnoredPerson::forConnectors($avatar->assistant->owner_id),
                ...($this->forgotten ? ['forgotten' => [$this->forgotten]] : []),
            ]);
        } catch (Throwable $exception) {
            Log::info('A connector did not take the list of ignored people.', ['avatar' => $this->avatarId, 'attempt' => $this->attempts(), 'message' => $exception->getMessage()]);

            if ($this->attempts() < $this->tries) {
                $this->release(60 * $this->attempts());
            }
        }
    }
}
