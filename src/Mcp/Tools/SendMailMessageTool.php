<?php

namespace Magicoli\AssistantMcpEngine\Mcp\Tools;

use DirectoryTree\ImapEngine\DraftMessage;
use DirectoryTree\ImapEngine\Enums\ImapFlag;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\Mail;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Mcp\Concerns\ComposesMailMessage;
use Magicoli\AssistantMcpEngine\Mcp\Concerns\HasToolAvailability;
use Magicoli\AssistantMcpEngine\Mcp\Concerns\ResolvesMailAccount;
use Magicoli\AssistantMcpEngine\Mcp\Confirmation;
use Magicoli\AssistantMcpEngine\Mcp\ToolGroup;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use RuntimeException;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mime\Address;
use Throwable;

/**
 * MCP has no primitive to pause and ask the user, so the `confirmed` flag is the only guardrail this
 * tool's contract can offer.
 */
#[Name('send_mail_message')]
#[Title('Send Mail Message')]
#[Description('Send an email, new or a reply (reply_to_uid). The first call, without confirmed, returns a preview and sends nothing; to keep a draft, use save_mail_draft.')]
class SendMailMessageTool extends Tool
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

        [$message, $fullBody, $attachments] = $composed;

        if (! $request->boolean('confirmed')) {
            return Response::json([
                'status' => 'preview',
                'saved' => false,
                'sent' => false,
                'note' => 'Preview only: nothing was sent, and nothing was saved anywhere, not even as a draft. '
                    .'Show this exact preview to the person. To send it, call again with confirmed=true and the same arguments '
                    .'only after their explicit yes to this preview: never from a general instruction to "handle" or "reply to" mail, '
                    .'nor from your own judgment that the text looks right. '
                    .'To keep it as a draft in the mailbox, call save_mail_draft with the same arguments.',
                'from' => $account->from_address,
                'to' => $request->string('to'),
                'bcc' => $this->bccList($message),
                'subject' => $request->string('subject'),
                'body' => $fullBody,
                'format' => 'html',
                'attachments' => $attachments,
            ]);
        }

        // getSymfonyTransport() returns exactly the transport Mailer::send() would use
        // internally — no Mailable wrapper needed, DraftMessage::email() is already the real
        // Symfony Email object.
        $transport = Mail::build($account->smtpConfig())->getSymfonyTransport();
        $sent = $transport->send($message->email(), Envelope::create($message->email()));

        $result = [
            'from' => $account->from_address,
            'to' => $request->string('to'),
            'bcc' => $this->bccList($message),
            'subject' => $request->string('subject'),
            'attachments' => $attachments,
        ];

        try {
            $folder = $account->standardFolder('sent_folder');

            if (! $folder) {
                throw new RuntimeException('this account has no Sent folder');
            }

            // Symfony leaves Bcc out of the message it sends; the sender's copy keeps it.
            $bcc = $message->email()->getHeaders()->get('Bcc');
            $uid = $folder->messages()->append(($bcc ? "{$bcc->toString()}\r\n" : '').$sent->toString(), [ImapFlag::Seen->value]);
        } catch (Throwable $exception) {
            return Response::json([
                'status' => 'sent_without_copy',
                'sent' => true,
                'saved' => false,
                'warning' => "The mail was sent, but its copy was NOT saved in the Sent folder ({$exception->getMessage()}). "
                    .'Tell the person plainly: it left, and there is no copy in their mailbox.',
                ...$result,
            ]);
        }

        return Response::json([
            'status' => 'sent',
            'sent' => true,
            'saved' => true,
            'note' => 'Sent, and copied to the Sent folder.',
            'sent_folder' => $folder->path(),
            'sent_uid' => $uid,
            ...$result,
        ]);
    }

    /** The bcc addresses the message carries, comma-separated, or null when none. */
    private function bccList(DraftMessage $message): ?string
    {
        return implode(', ', array_map(fn (Address $address): string => $address->getAddress(), $message->email()->getBcc())) ?: null;
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            ...$this->messageSchema($schema),
            'confirmed' => $schema->boolean()
                ->description(Confirmation::ARGUMENT)
                ->default(false),
        ];
    }
}
