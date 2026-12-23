<?php

namespace Magicoli\AssistantMcpEngine\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\Http;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Mcp\Concerns\UsesAssistantFiles;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Support\Talk\TalkRoom;

/**
 * Shares a file of the assistant's file space into the Talk conversation of the current turn, as the
 * assistant's own Nextcloud account, the way Talk's attach button does: the file shows in the chat with
 * its preview.
 */
#[Name('share_to_talk')]
#[Title('Share to Talk')]
#[Description('Attach a file of your file space (a photo, a document) to this Talk conversation: it shows in the chat with its preview, before your reply.')]
class ShareToTalkTool extends Tool
{
    use UsesAssistantFiles;

    public function __construct(public ?AssistantUser $user = null, public ?Assistant $assistant = null, public ?Server $server = null)
    {
        $this->dependsOnAssistantFiles();
        $this->depends(fn (): bool => app()->bound(TalkRoom::class), __('tools.registered.share_to_talk.unavailable_reason'));
    }

    public function handle(Request $request): Response
    {
        $path = $this->resolvePath($request->string('path'));

        if ($path instanceof Response) {
            return $path;
        }

        if ($path === '') {
            return Response::error('Name a file, as list_files gives it.');
        }

        $token = app(TalkRoom::class)->token;
        $login = (string) $this->assistant->nextcloud_login;
        $ocs = rtrim((string) config('assistant-mcp-engine.files.url'), '/').'/ocs/v2.php';

        try {
            $room = $this->nextcloud()->get("{$ocs}/apps/spreed/api/v4/room/{$token}");

            if ($room->status() === 404) {
                return Response::error("Your Nextcloud account ({$login}) is not a participant of this Talk conversation, so it cannot share files there: ask for it to be added to the conversation.");
            }

            $caption = trim($request->string('caption')->toString());
            $share = $this->nextcloud()->asForm()->post("{$ocs}/apps/files_sharing/api/v1/shares", array_filter([
                'shareType' => 10,
                'shareWith' => $token,
                'path' => '/'.$path,
                'talkMetaData' => $caption !== '' ? json_encode(['caption' => $caption], JSON_UNESCAPED_UNICODE) : null,
            ], fn (mixed $value): bool => $value !== null));
        } catch (ConnectionException $e) {
            return Response::error("Could not reach Nextcloud: {$e->getMessage()}");
        }

        if (! $share->successful() || $share->json('ocs.meta.status') !== 'ok') {
            $reason = $share->json('ocs.meta.message') ?: $share->status();

            return Response::error("Nextcloud did not share \"{$path}\" in this conversation: {$reason}");
        }

        return Response::text("\"{$path}\" is in the conversation, with its preview.");
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'path' => $schema->string()
                ->description('Path of the file, as list_files gives it')
                ->required(),
            'caption' => $schema->string()
                ->description('A short text shown with the file'),
        ];
    }

    private function nextcloud(): PendingRequest
    {
        return Http::timeout(30)->acceptJson()
            ->withBasicAuth((string) $this->assistant->nextcloud_login, (string) $this->assistant->nextcloud_password)
            ->withHeaders(['OCS-APIRequest' => 'true']);
    }
}
