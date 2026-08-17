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

/**
 * Folds mail.py's unread/latest/search into one tool: three near-identical "list messages"
 * commands would only differ by which filters are pre-applied, which is exactly what
 * optional parameters are for.
 */
#[Name('list_mail_messages')]
#[Title('List Mail Messages')]
#[Description('List messages in a mail account\'s folder, newest first. Use unseen_only to check for unread mail, search for a keyword search (subject/body/from), or neither for the most recent messages regardless of read state. Does not fetch full bodies — call read_mail_message with the returned uid for that.')]
class ListMailMessagesTool extends Tool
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

        $query = $folder->messages()->withHeaders()->newest()->limit($request->integer('limit', 20));

        if ($request->boolean('unseen_only')) {
            $query->unseen();
        }

        if ($term = $request->string('search')->trim()->value()) {
            $query->text($term);
        }

        return Response::json(
            $query->get()->map(fn ($message): array => [
                'uid' => $message->uid(),
                'from' => $message->from()?->email(),
                'subject' => $message->subject(),
                'date' => $message->date()?->toIso8601String(),
                'has_attachments' => $message->hasAttachments(),
            ])->all()
        );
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
            'folder' => $schema->string()
                ->description('IMAP folder name, e.g. INBOX, Sent, or the account\'s templates_folder (see list_mail_accounts) to check for a template before drafting a reply')
                ->default('INBOX'),
            'unseen_only' => $schema->boolean()
                ->description('Only unread messages')
                ->default(false),
            'search' => $schema->string()
                ->description('Optional keyword to search for across the message (subject, body, from) — omit to just list recent/unread mail'),
            'limit' => $schema->integer()
                ->min(1)
                ->max(50)
                ->default(20),
        ];
    }
}
