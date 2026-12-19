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
use Magicoli\AssistantMcpEngine\Models\AssistantMailAccount;

#[Name('list_mail_accounts')]
#[Title('List Mail Accounts')]
#[Description('List this user\'s configured mail accounts. Each has a short "type" (e.g. perso, boulot) and free-text "context" describing what that mailbox is for — read context to pick the right account_id for the other mail tools without asking the user to specify, unless genuinely ambiguous. "templates_folder"/"drafts_folder"/"sent_folder", when set, name folders in that account\'s own mailbox — check templates_folder with list_mail_messages before drafting a reply from scratch. "has_signature": true means send_mail_message will automatically append the account\'s real signature to whatever you send — never write your own signature, it would duplicate or fight the real one. "always_bcc", when set, are addresses send_mail_message and save_mail_draft add in bcc by themselves — never add them yourself. Never returns credentials or the signature text itself.')]
class ListMailAccountsTool extends Tool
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
        return Response::json(
            $this->availableMailAccounts()
                ->get(['id', 'label', 'type', 'context', 'from_name', 'from_address', 'signature', 'templates_folder', 'drafts_folder', 'sent_folder', 'always_bcc'])
                ->map(fn (AssistantMailAccount $account): array => [
                    'id' => $account->id,
                    'label' => $account->label,
                    'type' => $account->type,
                    'context' => $account->context,
                    'from_name' => $account->from_name,
                    'from_address' => $account->from_address,
                    'templates_folder' => $account->templates_folder,
                    'drafts_folder' => $account->drafts_folder,
                    'sent_folder' => $account->sent_folder,
                    'always_bcc' => $account->always_bcc,
                    'has_signature' => filled($account->signature),
                ])
        );
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
