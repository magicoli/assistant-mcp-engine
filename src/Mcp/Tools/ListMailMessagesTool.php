<?php

namespace Magicoli\AssistantMcpEngine\Mcp\Tools;

use DirectoryTree\ImapEngine\BodyStructurePart;
use DirectoryTree\ImapEngine\MessageInterface;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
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

/**
 * Folds mail.py's unread, latest and search into one tool: they only differ by their pre-applied
 * filters, which optional parameters express.
 */
#[Name('list_mail_messages')]
#[Title('List Mail Messages')]
#[Description('List messages in a mail account\'s folder, newest first. Use unseen_only to check for unread mail, search for a keyword search (subject/body/from), or neither for the most recent messages regardless of read state. Does not fetch full bodies — call read_mail_message with the returned uid for that.')]
class ListMailMessagesTool extends Tool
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
        $account = $this->resolveMailAccount($request);

        if (! $account) {
            return $this->unknownMailAccount($request);
        }

        $folderName = $request->string('folder', 'INBOX');
        $folder = $account->mailbox()->folders()->find($folderName);

        if (! $folder) {
            return Response::error("No folder named \"{$folderName}\" in this account.");
        }

        $query = $folder->messages()->withHeaders()->withBodyStructure()->newest()->limit($request->integer('limit', 20));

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
                'has_attachments' => $this->hasAttachments($message),
            ])->all()
        );
    }

    /**
     * From the message's BODYSTRUCTURE, its body never fetched: a part sent as an attachment,
     * or any part with a file name (images inline in the text included), the same parts
     * read_mail_message lists.
     */
    protected function hasAttachments(MessageInterface $message): bool
    {
        return collect($message->bodyStructure()?->flatten() ?? [])
            ->contains(fn (BodyStructurePart $part): bool => $part->disposition()?->isAttachment() || filled($part->filename()));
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
