<?php

namespace Magicoli\AssistantMcpEngine\Support\Ai;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Ai\Files\Image;
use Laravel\Ai\Files\StoredImage;

/**
 * The one way an image reaches an assistant's model, whatever brought it: a photo shared on Talk, an
 * image uploaded in the web chat, or an image a tool returned. Each is kept on a private disk and given
 * to the model as a stored image, so a conversation keeps its reference rather than its bytes.
 *
 * Images a tool returned during the current turn are listed here, so that only those are shown to the
 * model after the tool result that names them (see ShowToolImages).
 */
class AssistantImages
{
    public const DISK = 'local';

    /** Bytes per image: models take at most 5 MB once encoded in base64. */
    public const MAX_BYTES = 3_750_000;

    /** Images given to the model at once: per tool result, per message. */
    public const MAX_AT_ONCE = 4;

    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];

    /** @var array<string, true> Paths of the images tools returned in this turn. */
    private array $fromTools = [];

    /** Keeps an image under $folder; null when it is not an image a model reads, or too large. */
    public static function keep(string $contents, string $mimeType, string $folder): ?StoredImage
    {
        $extension = self::TYPES[strtolower(strtok($mimeType, ';'))] ?? null;

        if ($extension === null || $contents === '' || strlen($contents) > self::MAX_BYTES) {
            return null;
        }

        $path = 'assistant-images/'.trim($folder, '/').'/'.Str::uuid7().'.'.$extension;
        Storage::disk(self::DISK)->put($path, $contents);

        return Image::fromStorage($path, self::DISK);
    }

    /** Keeps an image a tool returned and gives the marker that stands for it in the tool's result. */
    public function keepFromTool(string $base64, string $mimeType): ?string
    {
        $contents = base64_decode($base64, true);
        $image = $contents === false ? null : self::keep($contents, $mimeType, 'tools');

        if ($image === null) {
            return null;
        }

        $this->fromTools[$image->path] = true;

        return '⟦image '.$image->path.'⟧';
    }

    /**
     * The marker of an image a tool returned earlier, so that it is shown again after the tool result that
     * gives it (see ShowImage); null when there is no such image.
     */
    public function again(string $path): ?string
    {
        if (! preg_match('/^assistant-images\/tools\/[0-9a-f-]+\.[a-z]+$/', $path) || ! Storage::disk(self::DISK)->exists($path)) {
            return null;
        }

        $this->fromTools[$path] = true;

        return '⟦image '.$path.'⟧';
    }

    /**
     * The images a tool returned in this turn that this tool result names.
     *
     * @return list<StoredImage>
     */
    public function namedIn(string $result): array
    {
        preg_match_all('/⟦image (assistant-images\/tools\/[0-9a-f-]+\.[a-z]+)⟧/', $result, $matches);

        return collect($matches[1])
            ->filter(fn (string $path): bool => isset($this->fromTools[$path]))
            ->unique()
            ->take(self::MAX_AT_ONCE)
            ->map(fn (string $path): StoredImage => Image::fromStorage($path, self::DISK))
            ->values()
            ->all();
    }
}
