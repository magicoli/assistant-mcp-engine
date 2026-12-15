<?php

namespace Magicoli\AssistantMcpEngine\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Number;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Mcp\Concerns\HasToolAvailability;
use Magicoli\AssistantMcpEngine\Mcp\Concerns\ResolvesMailAccount;
use Magicoli\AssistantMcpEngine\Mcp\ToolGroup;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Support\MailAttachmentStore;

/**
 * File contents never go through a tool call: the agent gets one signed URL per file and sends the
 * bytes itself, then attaches the files by id.
 */
#[Name('request_mail_attachment_upload')]
#[Title('Request Mail Attachment Upload')]
#[Description('First step to attach files to a mail (save_mail_draft or send_mail_message): give the names the files should carry in the mail, get one upload URL and id per file. Send each file\'s raw bytes with an HTTP PUT to its upload_url, for instance from a shell: curl --fail -T \'/local/path/photo.jpg\' \'<upload_url>\' (quote the URL). The local file name does not matter, the mail shows the name given here. Then pass the ids in the attachments argument of save_mail_draft or send_mail_message. Upload URLs expire after an hour, uploaded files after a day.')]
class RequestMailAttachmentUploadTool extends Tool
{
    use HasToolAvailability;
    use ResolvesMailAccount;

    public function __construct(public ?AssistantUser $user = null, public ?Assistant $assistant = null)
    {
        $this->depends(
            fn (): bool => $this->availableMailAccounts()->exists(),
            __('tools.groups.mail.unavailable_reason'),
        );
    }

    public function group(): ToolGroup
    {
        return ToolGroup::Mail;
    }

    public function handle(Request $request): Response
    {
        $store = app(MailAttachmentStore::class);
        $filenames = array_filter($request->array('filenames'), 'is_string');

        if ($filenames === []) {
            return Response::error('Give at least one file name in filenames.');
        }

        $store->prune($this->user->getKey());
        $uploads = [];

        foreach ($filenames as $filename) {
            $slot = $store->slot($this->user->getKey(), $filename);

            if ($slot === null) {
                return Response::error("\"{$filename}\" is not a usable file name. No upload URL was made.");
            }

            $uploads[] = $slot;
        }

        return Response::json([
            'uploads' => $uploads,
            'method' => 'PUT',
            'example' => "curl --fail -T '/local/path/{$uploads[0]['filename']}' '{$uploads[0]['upload_url']}'",
            'accepted_types' => MailAttachmentStore::allowedTypes(),
            'max_file_size' => Number::fileSize((int) config('assistant-mcp-engine.mail_attachments.max_file_size')),
            'max_message_size' => Number::fileSize((int) config('assistant-mcp-engine.mail_attachments.max_message_size')),
            'next' => 'Once every PUT answered 201, pass the ids in attachments to save_mail_draft or send_mail_message.',
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'filenames' => $schema->array()
                ->items($schema->string())
                ->description('The name each file should carry in the mail, with its extension, e.g. "Town hall before.jpg"')
                ->required(),
        ];
    }
}
