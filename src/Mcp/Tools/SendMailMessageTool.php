<?php

namespace Magicoli\AssistantMcpEngine\Mcp\Tools;

use Magicoli\AssistantMcpEngine\Mcp\Concerns\HasToolAvailability;
use Magicoli\AssistantMcpEngine\Mcp\Concerns\ResolvesMailAccount;
use Magicoli\AssistantMcpEngine\Mcp\ToolGroup;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use DirectoryTree\ImapEngine\DraftMessage;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\Mail;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Symfony\Component\Mailer\Envelope;

/**
 * MCP has no protocol-level "pause and ask the user" primitive — a generic client (Claude.ai,
 * ChatGPT) has no local execution capability to be interrupted mid-call the way Claude Code
 * can. The `confirmed` flag is the only guardrail this tool's own contract can offer, carrying
 * the same rule SKILL.md already enforces by convention for the human-run version of this task.
 */
#[Name('send_mail_message')]
#[Title('Send Mail Message')]
#[Description('Compose and optionally send an email from one of the user\'s accounts, as a new message or (with reply_to_uid) a threaded reply that quotes the original and sets In-Reply-To/References. Call this WITHOUT confirmed set (or confirmed=false) first — it returns the fully composed draft, including the account\'s signature and any quoted text, without sending anything. Show that exact draft to the person and get their explicit go-ahead before calling again with confirmed=true and the same arguments to actually send it. Never set confirmed=true on the first call, from a general instruction to "handle" or "reply to" mail, or from your own judgment that a draft looks reasonable — only after the person has seen this specific draft and approved it.')]
class SendMailMessageTool extends Tool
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

        $replyHeaders = [];
        $quoted = '';

        if ($uid = $request->integer('reply_to_uid')) {
            $replyToFolder = $request->string('reply_to_folder', 'INBOX');
            $folder = $account->mailbox()->folders()->find($replyToFolder);

            if (! $folder) {
                return Response::error("No folder named \"{$replyToFolder}\" in this account.");
            }

            $original = $folder->messages()->withHeaders()->withBody()->find($uid);

            if (! $original) {
                return Response::error("No message with uid {$uid} in {$replyToFolder} to reply to.");
            }

            if ($messageId = $original->messageId()) {
                $references = trim(($original->header('References')?->getValue() ?? '').' '.$messageId);
                $replyHeaders = ['In-Reply-To' => $messageId, 'References' => $references];
            }

            $originalBody = $original->text() ?? $original->html() ?? '';
            $quotedLines = collect(explode("\n", trim($originalBody)))->map(fn (string $line): string => "> {$line}")->implode("\n");
            $quoted = "\nLe {$original->date()?->toIso8601String()}, {$original->from()?->email()} a écrit :\n\n{$quotedLines}";
        }

        $signature = filled($account->signature) ? "\n\n-- \n{$account->signature}" : '';
        $fullBody = $request->string('body').$signature.$quoted;

        $draft = new DraftMessage(
            from: "{$account->from_name} <{$account->from_address}>",
            to: explode(',', $request->string('to')),
            cc: $request->filled('cc') ? explode(',', $request->string('cc')) : [],
            bcc: $request->filled('bcc') ? explode(',', $request->string('bcc')) : [],
            subject: $request->string('subject'),
            text: $fullBody,
            headers: $replyHeaders,
        );

        if (! $request->boolean('confirmed')) {
            return Response::json([
                'status' => 'draft',
                'from' => $account->from_address,
                'to' => $request->string('to'),
                'subject' => $request->string('subject'),
                'body' => $fullBody,
            ]);
        }

        // getSymfonyTransport() returns exactly the transport Mailer::send() would use
        // internally — no Mailable wrapper needed, DraftMessage::email() is already the real
        // Symfony Email object.
        $transport = Mail::build($account->smtpConfig())->getSymfonyTransport();
        $transport->send($draft->email(), Envelope::create($draft->email()));

        return Response::json([
            'status' => 'sent',
            'from' => $account->from_address,
            'to' => $request->string('to'),
            'subject' => $request->string('subject'),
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
            'to' => $schema->string()
                ->description('Comma-separated recipient address(es)')
                ->required(),
            'subject' => $schema->string()->required(),
            'body' => $schema->string()
                ->description('Plain-text body, before the account signature and any quoted reply text are appended')
                ->required(),
            'cc' => $schema->string()->description('Comma-separated address(es)'),
            'bcc' => $schema->string()->description('Comma-separated address(es)'),
            'reply_to_uid' => $schema->integer()->description('uid of the message being replied to, from list_mail_messages'),
            'reply_to_folder' => $schema->string()->default('INBOX'),
            'confirmed' => $schema->boolean()
                ->description('Only set true after the person has seen this exact draft and approved it — see the tool description')
                ->default(false),
        ];
    }
}
