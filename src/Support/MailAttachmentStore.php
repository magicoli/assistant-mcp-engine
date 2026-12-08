<?php

namespace Magicoli\AssistantMcpEngine\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * Files uploaded for a mail, one folder per user and upload id, until they are attached by id.
 * Uploads go to a signed URL, so the uploader needs no other credential.
 */
class MailAttachmentStore
{
    public const ROUTE = 'assistant-mcp-engine.mail-attachments.upload';

    /**
     * A new upload slot for a file of that name, with the signed URL to PUT its content to.
     *
     * @return array{id: string, filename: string, upload_url: string}|null null when the name is unusable
     */
    public function slot(int|string $userKey, string $filename): ?array
    {
        $filename = static::cleanName($filename);

        if ($filename === null) {
            return null;
        }

        $id = (string) Str::uuid();

        return [
            'id' => $id,
            'filename' => $filename,
            'upload_url' => URL::temporarySignedRoute(
                static::ROUTE,
                now()->addMinutes((int) config('assistant-mcp-engine.mail_attachments.url_minutes', 60)),
                ['upload' => $id, 'user' => $userKey, 'filename' => $filename],
            ),
        ];
    }

    /**
     * Stores an uploaded content, or says why it is refused.
     *
     * @return array{status: int, error?: string, id?: string, filename?: string, content_type?: string, size?: string}
     */
    public function store(int|string $userKey, string $id, string $filename, string $content): array
    {
        $filename = static::cleanName($filename);
        $maxSize = (int) config('assistant-mcp-engine.mail_attachments.max_file_size');

        if ($filename === null || ! Str::isUuid($id)) {
            return ['status' => 422, 'error' => 'Invalid upload.'];
        }

        if ($content === '') {
            return ['status' => 422, 'error' => 'The file is empty.'];
        }

        if (strlen($content) > $maxSize) {
            return ['status' => 413, 'error' => 'The file is larger than '.Number::fileSize($maxSize).'.'];
        }

        $type = (new \finfo(FILEINFO_MIME_TYPE))->buffer($content) ?: 'application/octet-stream';

        if (! in_array($type, static::allowedTypes(), true)) {
            return ['status' => 415, 'error' => "Files of type {$type} are not accepted, only ".implode(', ', static::allowedTypes()).'.'];
        }

        $disk = static::disk();
        $folder = static::folder($userKey, $id);
        $disk->deleteDirectory($folder);
        $disk->put("{$folder}/{$filename}", $content);

        return ['status' => 201, 'id' => $id, 'filename' => $filename, 'content_type' => $type, 'size' => Number::fileSize(strlen($content))];
    }

    /**
     * An uploaded file of this user.
     *
     * @return array{id: string, path: string, filename: string, content_type: string, bytes: int}|null
     */
    public function find(int|string $userKey, string $id): ?array
    {
        if (! Str::isUuid($id)) {
            return null;
        }

        $disk = static::disk();
        $file = $disk->files(static::folder($userKey, $id))[0] ?? null;

        if ($file === null) {
            return null;
        }

        return [
            'id' => $id,
            'path' => $disk->path($file),
            'filename' => basename($file),
            'content_type' => (string) $disk->mimeType($file),
            'bytes' => $disk->size($file),
        ];
    }

    /**
     * Removes this user's uploads older than the keeping time.
     */
    public function prune(int|string $userKey): void
    {
        $disk = static::disk();
        $limit = now()->subHours((int) config('assistant-mcp-engine.mail_attachments.keep_hours', 24))->getTimestamp();

        foreach ($disk->directories("mail-attachments/{$userKey}") as $folder) {
            $file = $disk->files($folder)[0] ?? null;

            if ($file === null || $disk->lastModified($file) < $limit) {
                $disk->deleteDirectory($folder);
            }
        }
    }

    /**
     * @return array<int, string>
     */
    public static function allowedTypes(): array
    {
        return (array) config('assistant-mcp-engine.mail_attachments.types', []);
    }

    /**
     * The name alone, without any path or control character, or null when nothing usable is left.
     */
    public static function cleanName(string $filename): ?string
    {
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F]/u', '', basename(str_replace('\\', '/', $filename))));

        return in_array($name, ['', '.', '..'], true) || mb_strlen($name) > 200 ? null : $name;
    }

    protected static function disk(): Filesystem
    {
        return Storage::disk(config('assistant-mcp-engine.mail_attachments.disk', 'local'));
    }

    protected static function folder(int|string $userKey, string $id): string
    {
        return "mail-attachments/{$userKey}/{$id}";
    }
}
