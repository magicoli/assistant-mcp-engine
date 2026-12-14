<?php

namespace Magicoli\AssistantMcpEngine\Mcp\Concerns;

use DirectoryTree\ImapEngine\DraftMessage;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Number;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Magicoli\AssistantMcpEngine\Models\AssistantMailAccount;
use Magicoli\AssistantMcpEngine\Support\MailAttachmentStore;
use ZBateson\MailMimeParser\Header\IdHeader;

/**
 * Builds a message from the account, as a new mail or a threaded reply: the account's signature,
 * then the quoted original, with In-Reply-To and References.
 */
trait ComposesMailMessage
{
    /**
     * The composed message, its full text body and its attachments, or a tool error.
     *
     * @return array{0: DraftMessage, 1: string, 2: array<int, array{filename: string, content_type: string, size: string}>}|Response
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
                // The parser gives ids without their angle brackets, and only the first one with getValue().
                $thread = $original->header('References');
                $ids = [...($thread instanceof IdHeader ? $thread->getIds() : []), $messageId];
                $replyHeaders = ['In-Reply-To' => "<{$messageId}>", 'References' => '<'.implode('> <', $ids).'>'];
            }

            $originalBody = $original->text() ?? $original->html() ?? '';
            $quotedLines = collect(explode("\n", trim($originalBody)))->map(fn (string $line): string => "> {$line}")->implode("\n");
            $quoted = "\nLe {$original->date()?->toIso8601String()}, {$original->from()?->email()} a écrit :\n\n{$quotedLines}";
        }

        $attachments = $this->uploadedAttachments($request);

        if ($attachments instanceof Response) {
            return $attachments;
        }

        // Not added again to a body copied from a preview, which already carries it.
        $body = $request->string('body');
        $signature = filled($account->signature) && ! $body->contains(trim($account->signature)) ? "\n\n-- \n{$account->signature}" : '';
        $fullBody = $body.$signature.$quoted;

        $message = new DraftMessage(
            from: "{$account->from_name} <{$account->from_address}>",
            to: explode(',', $request->string('to')),
            cc: $request->filled('cc') ? explode(',', $request->string('cc')) : [],
            bcc: $request->filled('bcc') ? explode(',', $request->string('bcc')) : [],
            subject: $request->string('subject'),
            text: $fullBody,
            headers: $replyHeaders,
            attachments: array_column($attachments, 'path'),
        );

        return [$message, $fullBody, array_map(fn (array $file): array => [
            'filename' => $file['filename'],
            'content_type' => $file['content_type'],
            'size' => Number::fileSize($file['bytes']),
        ], $attachments)];
    }

    /**
     * The files uploaded for this message, or an error when one is missing or they are too large together.
     *
     * @return array<int, array{id: string, path: string, filename: string, content_type: string, bytes: int}>|Response
     */
    protected function uploadedAttachments(Request $request): array|Response
    {
        $store = app(MailAttachmentStore::class);
        $files = [];

        foreach (array_filter($request->array('attachments'), 'is_string') as $id) {
            $file = $store->find($this->user->getKey(), $id);

            if ($file === null) {
                return Response::error("No uploaded file with id {$id}: get an upload URL with request_mail_attachment_upload and PUT the file first (uploads are kept a day). Nothing was saved or sent.");
            }

            $files[] = $file;
        }

        $total = array_sum(array_column($files, 'bytes'));
        $max = (int) config('assistant-mcp-engine.mail_attachments.max_message_size');

        if ($total > $max) {
            return Response::error('The attachments weigh '.Number::fileSize($total).' together, more than the '.Number::fileSize($max).' a message can carry. Nothing was saved or sent.');
        }

        return $files;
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
            'attachments' => $schema->array()
                ->items($schema->string())
                ->description('ids of files to attach, from request_mail_attachment_upload once the files were uploaded'),
        ];
    }
}
