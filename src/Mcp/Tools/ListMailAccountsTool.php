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
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Mcp\Concerns\HasToolAvailability;
use Magicoli\AssistantMcpEngine\Mcp\Concerns\ResolvesMailAccount;
use Magicoli\AssistantMcpEngine\Mcp\ToolGroup;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantMailAccount;

#[Name('list_mail_accounts')]
#[Title('List Mail Accounts')]
#[Description('List the mail accounts you can use. Pick the account_id from each one\'s context; ask only when it is truly ambiguous.')]
#[IsReadOnly]
class ListMailAccountsTool extends Tool
{
    use HasToolAvailability;
    use ResolvesMailAccount;

    public const NOTICE = 'templates_folder: look there with list_mail_messages before drafting a reply from scratch. '
        .'has_signature true: the account\'s real signature is added on sending, never write one yourself. '
        .'always_bcc: added in bcc on sending and on drafts, never add them yourself.';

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
        return Response::json([
            'notice' => self::NOTICE,
            'accounts' => $this->availableMailAccounts()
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
                ]),
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
