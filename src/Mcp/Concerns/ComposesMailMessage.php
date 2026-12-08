<?php

namespace Magicoli\AssistantMcpEngine\Mcp\Concerns;

use DirectoryTree\ImapEngine\DraftMessage;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Magicoli\AssistantMcpEngine\Models\AssistantMailAccount;

/**
 * Builds a message from the account, as a new mail or a threaded reply: the account's signature,
 * then the quoted original, with In-Reply-To and References.
 */
trait ComposesMailMessage
{
    /**
     * The composed message and its full text body, or a tool error.
     *
     * @return array{0: DraftMessage, 1: string}|Response
     */
    protected function composeMailMessage(Request $request, AssistantMailAccount $account): array|Response
    {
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

        $message = new DraftMessage(
            from: "{$account->from_name} <{$account->from_address}>",
            to: explode(',', $request->string('to')),
            cc: $request->filled('cc') ? explode(',', $request->string('cc')) : [],
            bcc: $request->filled('bcc') ? explode(',', $request->string('bcc')) : [],
            subject: $request->string('subject'),
            text: $fullBody,
            headers: $replyHeaders,
        );

        return [$message, $fullBody];
    }

    /**
     * The arguments of a composed message.
     *
     * @return array<string, Type>
     */
    protected function messageSchema(JsonSchema $schema): array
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
        ];
    }
}
