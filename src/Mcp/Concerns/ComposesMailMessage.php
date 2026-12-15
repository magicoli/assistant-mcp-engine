<?php

namespace Magicoli\AssistantMcpEngine\Mcp\Concerns;

use DirectoryTree\ImapEngine\DraftMessage;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Magicoli\AssistantMcpEngine\Models\AssistantMailAccount;
use Magicoli\AssistantMcpEngine\Support\MailAttachmentStore;
use Symfony\Component\Mime\HtmlToTextConverter\LeagueHtmlToMarkdownConverter;
use ZBateson\MailMimeParser\Header\IdHeader;

/**
 * Builds a message from the account, as a new mail or a threaded reply, in HTML with a plain-text
 * part: the body, the account's signature, then the quoted original, with In-Reply-To and References.
 */
trait ComposesMailMessage
{
    /**
     * The composed message, its plain-text body and its attachments, or a tool error. The body is
     * Markdown, or the full HTML of html_body (a filled-in template): the mail goes as HTML with a
     * plain-text part, the account's signature at the end of both, then the quoted original of a reply.
     *
     * @return array{0: DraftMessage, 1: string, 2: array<int, array{filename: string, content_type: string, size: string}>}|Response
     */
    protected function composeMailMessage(Request $request, AssistantMailAccount $account): array|Response
    {
        $markdown = (string) $request->string('body');
        $givenHtml = (string) $request->string('html_body');

        if (blank($markdown) && blank($givenHtml)) {
            return Response::error('The mail has no body: give body (Markdown) or html_body.');
        }

        $replyHeaders = [];
        $quotedText = '';
        $quotedHtml = '';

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

            $originalBody = trim($original->text() ?? $this->htmlToText($original->html() ?? ''));
            $intro = "Le {$original->date()?->toIso8601String()}, {$original->from()?->email()} a écrit :";
            $quotedText = "\n{$intro}\n\n".collect(explode("\n", $originalBody))->map(fn (string $line): string => "> {$line}")->implode("\n");
            $quotedHtml = '<p>'.e($intro).'</p><blockquote>'.nl2br(e($originalBody)).'</blockquote>';
        }

        $attachments = $this->uploadedAttachments($request);

        if ($attachments instanceof Response) {
            return $attachments;
        }

        if (filled($givenHtml)) {
            $html = $givenHtml;
            $text = $this->htmlToText($givenHtml);
        } else {
            $html = Str::markdown($markdown, ['html_input' => 'escape', 'allow_unsafe_links' => false]);
            $text = $markdown;
        }

        // A signature may be HTML; neither part gets it twice, as in a body copied from a preview.
        $signature = trim((string) $account->signature);
        $signatureIsHtml = $signature !== strip_tags($signature);
        $signatureText = $signatureIsHtml ? $this->htmlToText($signature) : $signature;

        if (filled($signature) && ! str_contains($text, $signatureText)) {
            $text .= "\n\n-- \n{$signatureText}";
            $html = $this->beforeBodyEnd($html, '<div class="signature">-- <br>'.($signatureIsHtml ? $signature : nl2br(e($signature))).'</div>');
        }

        $text .= $quotedText;
        $html = $this->beforeBodyEnd($html, $quotedHtml);

        $message = new DraftMessage(
            from: "{$account->from_name} <{$account->from_address}>",
            to: explode(',', $request->string('to')),
            cc: $request->filled('cc') ? explode(',', $request->string('cc')) : [],
            bcc: $request->filled('bcc') ? explode(',', $request->string('bcc')) : [],
            subject: $request->string('subject'),
            text: $text,
            html: $html,
            headers: $replyHeaders,
            attachments: array_column($attachments, 'path'),
        );

        return [$message, $text, array_map(fn (array $file): array => [
            'filename' => $file['filename'],
            'content_type' => $file['content_type'],
            'size' => Number::fileSize($file['bytes']),
        ], $attachments)];
    }

    /** Readable plain text of an HTML body: lists, quotes and links kept as Markdown. */
    protected function htmlToText(string $html): string
    {
        return trim((new LeagueHtmlToMarkdownConverter)->convert($html, 'UTF-8'));
    }

    /** $fragment inside a full HTML document's body, or after a fragment. */
    private function beforeBodyEnd(string $html, string $fragment): string
    {
        if ($fragment === '') {
            return $html;
        }

        $end = strripos($html, '</body>');

        return $end === false ? $html.$fragment : substr_replace($html, $fragment, $end, 0);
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
                ->description('The body in Markdown (paragraphs, **bold**, *italics*, - lists, > quotes, [links](https://...)), sent as HTML with a plain-text part. The account signature and any quoted reply are added after it: never write a signature. Leave out when giving html_body.'),
            'html_body' => $schema->string()
                ->description('Instead of body: a full HTML body, typically an HTML template read with read_mail_message include_html=true and filled in. The plain-text part is made from it; the signature is added.'),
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
