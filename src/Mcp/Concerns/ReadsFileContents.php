<?php

namespace Magicoli\AssistantMcpEngine\Mcp\Concerns;

use finfo;
use Illuminate\Support\Str;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Magicoli\AssistantMcpEngine\Support\Ai\AssistantImages;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;
use Throwable;

/**
 * Reads a file's bytes in memory, for reading only: text and PDF come back as text,
 * images as images: to an MCP client ($this->server set) in the response, to an assistant's own
 * model through AssistantImages, which keeps a copy. Nothing is run or opened by another program.
 */
trait ReadsFileContents
{
    public const MAX_BYTES = 10 * 1024 * 1024;

    public const MAX_IMAGE_BYTES = 5 * 1024 * 1024;

    public const MAX_TEXT_CHARACTERS = 50_000;

    public const IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    /** What the reader is told about where the content comes from. */
    abstract protected function contentsSource(): array;

    protected function readContents(string $name, string $contents): Response|ResponseFactory
    {
        $size = strlen($contents);

        if ($size > self::MAX_BYTES) {
            return Response::error("\"{$name}\" is too large to read (".$this->megabytes($size).' MB, at most '.$this->megabytes(self::MAX_BYTES).' MB).');
        }

        $type = (new finfo(FILEINFO_MIME_TYPE))->buffer($contents) ?: 'application/octet-stream';

        return match (true) {
            in_array($type, self::IMAGE_TYPES, true) => $this->image($name, $type, $contents),
            $type === 'application/pdf' => $this->text($name, $type, $size, $this->pdfText($contents)),
            str_starts_with($type, 'text/') => $this->text($name, $type, $size, $this->plainText($contents, $type)),
            default => Response::error("\"{$name}\" ({$type}) cannot be read: only text files, PDFs and images (PNG, JPEG, GIF, WebP) can."),
        };
    }

    protected function image(string $name, string $type, string $contents): Response|ResponseFactory
    {
        $max = $this->server ? self::MAX_IMAGE_BYTES : AssistantImages::MAX_BYTES;

        if (strlen($contents) > $max) {
            return Response::error("\"{$name}\" is too large to show (".$this->megabytes(strlen($contents)).' MB, at most '.$this->megabytes($max).' MB for an image).');
        }

        $about = Response::json([...$this->contentsSource(), 'filename' => $name, 'content_type' => $type]);

        return $this->server
            ? Response::make([$about, Response::image($contents, $type)])
            : Response::text($about->content()."\n".app(AssistantImages::class)->keepFromTool(base64_encode($contents), $type));
    }

    protected function text(string $name, string $type, int $size, ?string $text): Response
    {
        if ($text === null) {
            return Response::error("\"{$name}\" could not be read as {$type}.");
        }

        $text = trim($text);

        if ($text === '') {
            return Response::error("\"{$name}\" has no readable text (a scanned PDF, for example).");
        }

        return Response::json([
            ...$this->contentsSource(),
            'filename' => $name,
            'content_type' => $type,
            'size' => $size,
            'truncated' => mb_strlen($text) > self::MAX_TEXT_CHARACTERS,
            'text' => Str::substr($text, 0, self::MAX_TEXT_CHARACTERS),
        ]);
    }

    protected function pdfText(string $contents): ?string
    {
        $config = new Config;
        $config->setRetainImageContent(false);
        $config->setDecodeMemoryLimit(self::MAX_BYTES * 5);

        try {
            return (new Parser([], $config))->parseContent($contents)->getText();
        } catch (Throwable) {
            return null;
        }
    }

    protected function plainText(string $contents, string $type): string
    {
        $encoding = mb_detect_encoding($contents, ['UTF-8', 'Windows-1252', 'ISO-8859-1'], true) ?: 'UTF-8';
        $text = mb_convert_encoding($contents, 'UTF-8', $encoding);

        return $type === 'text/html' ? html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8') : $text;
    }

    protected function megabytes(int $bytes): string
    {
        return number_format($bytes / 1024 / 1024, 1);
    }
}
