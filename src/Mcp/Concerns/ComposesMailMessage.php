<?php

namespace Magicoli\AssistantMcpEngine\Mcp\Concerns;

use DirectoryTree\ImapEngine\DraftMessage;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Arr;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use Magicoli\AssistantMcpEngine\Models\AssistantMailAccount;
use Magicoli\AssistantMcpEngine\Support\AssistantFiles;
use Magicoli\AssistantMcpEngine\Support\MailAttachmentStore;
use Symfony\Component\Mime\HtmlToTextConverter\LeagueHtmlToMarkdownConverter;
use Symfony\Component\Mime\MimeTypes;
use ZBateson\MailMimeParser\Header\IdHeader;

/**
 * Builds a message from the account, as a new mail or a threaded reply, in HTML with a plain-text
 * part: the body, the account's signature, then the quoted original, with In-Reply-To and References.
 * Uploaded files and files of the assistant's own file space go with it as attachments.
 */
trait ComposesMailMessage
{
    /**
     * The composed message, its plain-text body and its attachments, or a tool error. The body is
     * Markdown, or the full HTML of html_body (a filled-in template): the mail goes as HTML with a
     * plain-text part, the account's signature at the end of both, then the quoted original of a reply.
     *
     * @return array{0: DraftMessage, 1: string, 2: array<int, array{filename: string, content_type: string, size: string, path?: string}>}|Response
     */
    protected function composeMailMessage(Request $request, AssistantMailAccount $account): array|Response
    {
        $markdown = (string) $request->string('body');
        $givenHtml = (string) $request->string('html_body');

        if (blank($markdown) && blank($givenHtml)) {
            return Response::error('The mail has no body: give body (Markdown) or html_body.');
        }

        $attachments = $this->mailAttachments(array_values(array_filter((array) $request->get('attachments', []), filled(...))));

        if ($attachments instanceof Response) {
            return $attachments;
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
            bcc: $this->mailBcc($request, $account),
            subject: $request->string('subject'),
            text: $text,
            html: $html,
            headers: $replyHeaders,
        );

        foreach ($attachments as $file) {
            isset($file['contents'])
                ? $message->email()->attach($file['contents'], $file['filename'], $file['content_type'])
                : $message->email()->attachFromPath($file['upload'], $file['filename'], $file['content_type']);
        }

        return [$message, $text, array_map(fn (array $file): array => [
            'filename' => $file['filename'],
            'content_type' => $file['content_type'],
            'size' => Number::fileSize($file['bytes']),
            ...Arr::only($file, 'path'),
        ], $attachments)];
    }

    /**
     * The bcc given, then the account's always_bcc addresses not already in it.
     *
     * @return array<int, string>
     */
    private function mailBcc(Request $request, AssistantMailAccount $account): array
    {
        $given = array_values(array_filter(array_map(trim(...), explode(',', (string) $request->string('bcc')))));
        $known = array_map(strtolower(...), $given);

        return [...$given, ...array_diff($account->alwaysBcc(), $known)];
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
     * The files to attach, in the order given: an upload by its id, anything else by its path in the
     * assistant's file space, read as read_file reads it. An error when one is missing or out of reach,
     * or when they are too large together.
     *
     * @param  array<int, mixed>  $given
     * @return array<int, array{filename: string, content_type: string, bytes: int, path?: string, contents?: string, upload?: string}>|Response
     */
    protected function mailAttachments(array $given): array|Response
    {
        $files = AssistantFiles::for($this->assistant);
        $driver = $files && collect($given)->contains(fn (mixed $item): bool => ! Str::isUuid($item)) ? $files->disk()->getDriver() : null;
        $found = [];

        try {
            foreach ($given as $item) {
                $file = Str::isUuid($item) ? $this->uploadedFile($item) : $this->fileSpaceFile((string) $item, $files, $driver);

                if ($file instanceof Response) {
                    return $file;
                }

                $found[] = $file;
            }

            $total = array_sum(array_column($found, 'bytes'));
            $max = (int) config('assistant-mcp-engine.mail_attachments.max_message_size');

            if ($total > $max) {
                return Response::error('The attachments weigh '.Number::fileSize($total).' together, more than the '.Number::fileSize($max).' a message can carry. Nothing was saved or sent.');
            }

            return array_map(fn (array $file): array => isset($file['path'])
                ? [...$file, 'content_type' => $this->fileSpaceType($driver, $file), 'contents' => $driver->read($file['path'])]
                : $file, $found);
        } catch (FilesystemException $e) {
            return Response::error("Could not read an attachment: {$e->getMessage()} Nothing was saved or sent.");
        }
    }

    /** @return array{upload: string, filename: string, content_type: string, bytes: int}|Response */
    private function uploadedFile(string $id): array|Response
    {
        $file = app(MailAttachmentStore::class)->find($this->user->getKey(), $id);

        return $file
            ? ['upload' => $file['path'], ...Arr::only($file, ['filename', 'content_type', 'bytes'])]
            : Response::error("No uploaded file with id {$id}: get an upload URL with request_mail_attachment_upload and PUT the file first (uploads are kept a day). Nothing was saved or sent.");
    }

    /** @return array{path: string, filename: string, bytes: int}|Response */
    private function fileSpaceFile(string $given, ?AssistantFiles $files, ?FilesystemOperator $driver): array|Response
    {
        if (! $files || ! $driver) {
            return Response::error("\"{$given}\" is not the id of an uploaded file, and this assistant has no file space to attach files from. Nothing was saved or sent.");
        }

        $path = $files->normalize($given);

        if ($path === null || $path === '') {
            return Response::error("\"{$given}\" is outside your files. Nothing was saved or sent.");
        }

        if (! $driver->fileExists($path)) {
            return Response::error("No file \"{$given}\" in your files. Nothing was saved or sent.");
        }

        return ['path' => $path, 'filename' => basename($path), 'bytes' => $driver->fileSize($path)];
    }

    /**
     * The type a file's name says, else the one the file space gives.
     *
     * @param  array{path: string, filename: string}  $file
     */
    private function fileSpaceType(FilesystemOperator $driver, array $file): string
    {
        if ($type = MimeTypes::getDefault()->getMimeTypes(pathinfo($file['filename'], PATHINFO_EXTENSION))[0] ?? null) {
            return $type;
        }

        try {
            return $driver->mimeType($file['path']);
        } catch (FilesystemException) {
            return 'application/octet-stream';
        }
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
            'reply_to_uid' => $schema->integer()->description('uid of the message being replied to, from list_mail_messages: the reply quotes it and is threaded'),
            'reply_to_folder' => $schema->string()->default('INBOX'),
            'attachments' => $schema->array()
                ->items($schema->string())
                ->description('Files to attach, each one either its path in your file space as list_files gives it (your own folder or a folder shared with you), or the id request_mail_attachment_upload gave once the file was uploaded. Each keeps its own name and type; '.Number::fileSize((int) config('assistant-mcp-engine.mail_attachments.max_message_size')).' at most in all.'),
        ];
    }
}
