<?php

namespace Magicoli\AssistantMcpEngine\Mcp\Tools;

use Magicoli\AssistantMcpEngine\Mcp\Concerns\HasToolAvailability;
use Magicoli\AssistantMcpEngine\Mcp\Concerns\ResolvesMailAccount;
use Magicoli\AssistantMcpEngine\Mcp\ToolGroup;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;

#[Name('read_mail_message')]
#[Title('Read Mail Message')]
#[Description('Read one message in full — from/to/cc/subject/date/body/attachments. Leaves the message unread by default (set mark_as_read to true only when actually asked to mark it read).')]
class ReadMailMessageTool extends Tool
{
    use HasToolAvailability;
    use ResolvesMailAccount;

    public function __construct(public ?AssistantUser $user = null)
    {
        $this->depends(
            fn (): bool => (bool) $this->user?->mailAccounts()->exists(),
            __('tools.groups.mail.unavailable_reason'),
        );
    }

    public function group(): ToolGroup
    {
        return ToolGroup::Mail;
    }

    public function handle(Request $request): Response
    {
        $account = $this->resolveMailAccount($request);

        if (! $account) {
            return Response::error("No mail account with id {$request->integer('mail_account_id')}.");
        }

        $folderName = $request->string('folder', 'INBOX');
        $folder = $account->mailbox()->folders()->find($folderName);

        if (! $folder) {
            return Response::error("No folder named \"{$folderName}\" in this account.");
        }

        $query = $folder->messages()->withHeaders()->withBody();

        // ImapEngine's own default already leaves a fetched message unread — markAsRead() is
        // only needed for the explicit opt-in case, matching mail.py's own readonly cmd_read().
        if ($request->boolean('mark_as_read')) {
            $query->markAsRead();
        }

        $message = $query->find($request->integer('uid'));

        if (! $message) {
            return Response::error("No message with uid {$request->integer('uid')} in {$folder->path()}.");
        }

        return Response::json([
            'uid' => $message->uid(),
            'from' => ['name' => $message->from()?->name(), 'email' => $message->from()?->email()],
            'to' => collect($message->to())->map(fn ($address) => $address->email())->all(),
            'cc' => collect($message->cc())->map(fn ($address) => $address->email())->all(),
            'subject' => $message->subject(),
            'date' => $message->date()?->toIso8601String(),
            'message_id' => $message->messageId(),
            'body' => $message->text() ?? $message->html(),
            'attachments' => collect($message->attachments())
                ->map(fn ($attachment) => ['filename' => $attachment->filename(), 'content_type' => $attachment->contentType()])
                ->all(),
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'mail_account_id' => $schema->integer()
                ->description('id from list_mail_accounts')
                ->required(),
            'folder' => $schema->string()->default('INBOX'),
            'uid' => $schema->integer()
                ->description('From list_mail_messages')
                ->required(),
            'mark_as_read' => $schema->boolean()->default(false),
        ];
    }
}
