<?php

namespace Magicoli\AssistantMcpEngine\Mcp\Tools;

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
use Magicoli\AssistantMcpEngine\Mcp\Concerns\OwnsMailDrafts;
use Magicoli\AssistantMcpEngine\Mcp\Concerns\ResolvesMailAccount;
use Magicoli\AssistantMcpEngine\Mcp\ToolGroup;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Throwable;

#[Name('delete_mail_draft')]
#[Title('Delete Mail Draft')]
#[Description('Delete a draft you saved yourself with save_mail_draft, by the uid it returned: only in the account\'s drafts folder, and only drafts this assistant saved. Anything else (a person\'s draft, another assistant\'s, any other message) is refused.')]
class DeleteMailDraftTool extends Tool
{
    use HasToolAvailability;
    use OwnsMailDrafts;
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

        $folder = $this->draftsFolder($account);

        if (! $folder) {
            return Response::error('No drafts folder found in this account: nothing was deleted.');
        }

        $uid = $request->integer('uid');
        $draft = $folder->messages()->withHeaders()->find($uid);

        if (! $draft) {
            return Response::error("No message with uid {$uid} in {$folder->path()}: nothing was deleted.");
        }

        if (! $this->isOwnDraft($draft)) {
            return Response::error("Message {$uid} in {$folder->path()} was not saved by this assistant: it was NOT deleted.");
        }

        try {
            $folder->messages()->destroy($uid, expunge: true);
        } catch (Throwable $exception) {
            return Response::error("The draft was NOT deleted: {$exception->getMessage()}");
        }

        return Response::json(['status' => 'deleted', 'folder' => $folder->path(), 'uid' => $uid]);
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
            'uid' => $schema->integer()
                ->description('The uid save_mail_draft returned')
                ->required(),
        ];
    }
}
