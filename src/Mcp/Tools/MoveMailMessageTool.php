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
use Magicoli\AssistantMcpEngine\Mcp\Concerns\ResolvesMailAccount;
use Magicoli\AssistantMcpEngine\Mcp\ToolGroup;
use Magicoli\AssistantMcpEngine\Models\Assistant;

/** No confirmation gate, unlike send_mail_message: reversible (move it back), no third-party blast radius. */
#[Name('move_mail_message')]
#[Title('Move Mail Message')]
#[Description('Move a message from one IMAP folder to another within the same account. Reversible — no confirmation required.')]
class MoveMailMessageTool extends Tool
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

        $fromFolder = $request->string('from_folder', 'INBOX');
        $folder = $account->mailbox()->folders()->find($fromFolder);

        if (! $folder) {
            return Response::error("No folder named \"{$fromFolder}\" in this account.");
        }

        $moved = $folder->messages()->uid($request->integer('uid'))->move($request->string('to_folder'));

        if ($moved === 0) {
            return Response::error("Message uid {$request->integer('uid')} not found in {$folder->path()}.");
        }

        return Response::json(['status' => 'moved', 'uid' => $request->integer('uid'), 'to' => $request->string('to_folder')]);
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
                ->description('From list_mail_messages')
                ->required(),
            'from_folder' => $schema->string()->default('INBOX'),
            'to_folder' => $schema->string()
                ->description('Destination IMAP folder')
                ->required(),
        ];
    }
}
