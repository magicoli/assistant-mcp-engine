<?php

namespace Magicoli\AssistantMcpEngine\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\PathTraversalDetected;
use League\Flysystem\WhitespacePathNormalizer;
use Magicoli\AssistantMcpEngine\Models\Assistant;

/**
 * An assistant's file space: the root of its own Nextcloud account, as Nextcloud shows
 * it. That is its own folder (named after its slug) plus whatever is shared with that
 * account. It writes in its own folder and in the common folders the configuration
 * names (files.common), which every assistant shares; the rest is read only. Other
 * assistants' folders are never shared with it, so Nextcloud keeps them out of reach.
 */
class AssistantFiles
{
    public function __construct(public readonly Assistant $assistant) {}

    public static function for(?Assistant $assistant): ?static
    {
        return $assistant && static::isAvailableFor($assistant) ? new static($assistant) : null;
    }

    public static function isAvailableFor(Assistant $assistant): bool
    {
        $config = config('assistant-mcp-engine.files');

        return filled($assistant->nextcloud_login)
            && filled($assistant->nextcloud_password)
            && ($config['driver'] !== 'webdav' || filled($config['url'] ?? null));
    }

    /** The folder the assistant may write in, as its paths start: "pam/". */
    public function ownFolder(): string
    {
        return $this->assistant->slug.'/';
    }

    public function disk(): Filesystem
    {
        $config = config('assistant-mcp-engine.files');
        $login = $this->assistant->nextcloud_login;

        return Storage::build(match ($config['driver']) {
            'webdav' => [
                'driver' => 'webdav',
                'baseUri' => rtrim($config['url'], '/').'/',
                'userName' => $login,
                'password' => $this->assistant->nextcloud_password,
                'prefix' => 'remote.php/dav/files/'.$login.'/',
                'throw' => true,
            ],
            default => [...$config, 'root' => rtrim($config['root'], '/').'/'.$login, 'throw' => true],
        });
    }

    /**
     * The path relative to the root of the file space ("" for the root itself), or null
     * when it would leave it.
     */
    public function normalize(string $path): ?string
    {
        try {
            return (new WhitespacePathNormalizer)->normalizePath($path);
        } catch (PathTraversalDetected) {
            return null;
        }
    }

    /**
     * Nextcloud's own preview of a file the assistant's account can read, at most $size pixels on
     * its longest side: what Nextcloud shows of an image, whatever its original format.
     *
     * @return array{0: string, 1: string} the image and its type
     */
    public function preview(string $fileId, int $size = 1600): array
    {
        $response = Http::timeout(30)
            ->withBasicAuth($this->assistant->nextcloud_login, $this->assistant->nextcloud_password)
            ->get(rtrim((string) config('assistant-mcp-engine.files.url'), '/').'/index.php/core/preview', ['fileId' => $fileId, 'x' => $size, 'y' => $size, 'a' => 1])
            ->throw();

        return [$response->body(), strtok((string) $response->header('Content-Type'), ';') ?: 'image/jpeg'];
    }

    /**
     * Nextcloud's permanent link to a file, which opens it for anyone it is shared with; null when the
     * file space is not on Nextcloud or the file cannot be found.
     */
    public function link(string $path): ?string
    {
        $config = config('assistant-mcp-engine.files');

        if ($config['driver'] !== 'webdav') {
            return null;
        }

        $url = rtrim((string) $config['url'], '/');
        $login = $this->assistant->nextcloud_login;

        try {
            $response = Http::timeout(15)
                ->withBasicAuth($login, $this->assistant->nextcloud_password)
                ->withHeaders(['Depth' => '0'])
                ->withBody('<?xml version="1.0"?><d:propfind xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns"><d:prop><oc:fileid/></d:prop></d:propfind>', 'application/xml')
                ->send('PROPFIND', $url.'/remote.php/dav/files/'.rawurlencode($login).'/'.implode('/', array_map('rawurlencode', explode('/', $path))));
        } catch (\Throwable) {
            return null;
        }

        return $response->successful() && preg_match('/<oc:fileid>(\d+)<\/oc:fileid>/', $response->body(), $match)
            ? $url.'/f/'.$match[1]
            : null;
    }

    /**
     * The folders every assistant writes in, as their paths start: ["Team/"].
     *
     * @return list<string>
     */
    public function commonFolders(): array
    {
        return collect((array) config('assistant-mcp-engine.files.common', []))
            ->map(fn (mixed $folder): string => trim((string) $folder, '/ '))
            ->filter()
            ->map(fn (string $folder): string => $folder.'/')
            ->values()
            ->all();
    }

    /** Whether a normalized path lies inside a common folder, where others work too. */
    public function isCommon(string $path): bool
    {
        return collect($this->commonFolders())->contains(fn (string $folder): bool => str_starts_with($path, $folder));
    }

    /** Whether a normalized path lies inside the assistant's own folder or a common folder. */
    public function isWritable(string $path): bool
    {
        return str_starts_with($path, $this->ownFolder()) || $this->isCommon($path);
    }
}
