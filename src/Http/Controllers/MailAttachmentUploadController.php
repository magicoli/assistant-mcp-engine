<?php

namespace Magicoli\AssistantMcpEngine\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Magicoli\AssistantMcpEngine\Support\MailAttachmentStore;

/**
 * PUT /api/mail-attachments/{upload}: the raw content of a file to attach to a mail, sent to the
 * signed URL request_mail_attachment_upload gave (the signature carries the user and the file name).
 */
class MailAttachmentUploadController
{
    public function __invoke(Request $request, string $upload, MailAttachmentStore $store): JsonResponse
    {
        $maxSize = (int) config('assistant-mcp-engine.mail_attachments.max_file_size');

        if ((int) $request->header('Content-Length') > $maxSize) {
            return response()->json(['error' => 'The file is too large.'], 413);
        }

        $result = $store->store((string) $request->query('user'), $upload, (string) $request->query('filename'), $request->getContent());

        return response()->json(Arr::except($result, 'status'), $result['status']);
    }
}
