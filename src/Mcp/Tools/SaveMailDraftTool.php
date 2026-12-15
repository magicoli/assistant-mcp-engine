<?php

namespace Magicoli\AssistantMcpEngine\Mcp\Tools;

use DirectoryTree\ImapEngine\Enums\ImapFlag;
use DirectoryTree\ImapEngine\FolderInterface;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Filament\App\Resources\MailAccounts\Schemas\MailAccountForm;
use Magicoli\AssistantMcpEngine\Mcp\Concerns\ComposesMailMessage;
use Magicoli\AssistantMcpEngine\Mcp\Concerns\HasToolAvailability;
use Magicoli\AssistantMcpEngine\Mcp\Concerns\ResolvesMailAccount;
use Magicoli\AssistantMcpEngine\Mcp\ToolGroup;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantMailAccount;
use Throwable;

/**
 * Saves a composed message in the account's drafts folder over IMAP, flagged as a draft, where
 * the person finds it in their own mail app. Nothing is sent.
 */
#[Name('save_mail_draft')]
#[Title('Save Mail Draft')]
#[Description('Save an email as a draft in the Drafts folder of one of the user\'s accounts, composed exactly like send_mail_message (signature, quoted original and threading for a reply, files attached through request_mail_attachment_upload). Nothing is sent: the person finds the draft in their own mail app, where they can edit and send it. The result gives the folder and uid of the saved draft; only report a draft as saved when this tool returned status "saved".')]
class SaveMailDraftTool extends Tool
{
    use ComposesMailMessage;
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

        $composed = $this->composeMailMessage($request, $account);

        if ($composed instanceof Response) {
            return $composed;
        }

        [$message, , $attachments] = $composed;

        $folder = $this->draftsFolder($account, $request->string('folder')->toString());

        if (! $folder) {
            return Response::error('No drafts folder found in this account: the draft was NOT saved. Pass the folder argument with the right folder name (see list_mail_messages).');
        }

        try {
            // Symfony leaves Bcc out of the raw message, as it must when sending: a draft keeps it.
            $bcc = $message->email()->getHeaders()->get('Bcc');
            $uid = $folder->messages()->append(($bcc ? "{$bcc->toString()}\r\n" : '').$message, [ImapFlag::Draft->value, ImapFlag::Seen->value]);
        } catch (Throwable $exception) {
            return Response::error("The draft was NOT saved: {$exception->getMessage()}");
        }

        return Response::json([
            'status' => 'saved',
            'saved' => true,
            'sent' => false,
            'folder' => $folder->path(),
            'uid' => $uid,
            'from' => $account->from_address,
            'to' => $request->string('to'),
            'subject' => $request->string('subject'),
            'attachments' => $attachments,
        ]);
    }

    /**
     * The folder given in the call, else the account's drafts folder, else the one the account form
     * would pick (\Drafts flag, then a name with "draft").
     */
    private function draftsFolder(AssistantMailAccount $account, string $name): ?FolderInterface
    {
        $folders = $account->mailbox()->folders()->get();
        $path = $name !== '' ? $name : ($account->drafts_folder ?: (MailAccountForm::selectStandardFolders(
            $folders->map(fn (FolderInterface $folder): array => ['path' => $folder->path(), 'flags' => $folder->flags()]),
            [],
        )['drafts_folder'] ?? null));

        return $path ? $folders->first(fn (FolderInterface $folder): bool => $folder->path() === $path) : null;
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            ...$this->messageSchema($schema),
            'folder' => $schema->string()->description('Folder path, only to save somewhere else than the account\'s drafts folder'),
        ];
    }
}
