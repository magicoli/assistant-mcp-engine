<?php

namespace Magicoli\AssistantMcpEngine\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use League\Flysystem\FilesystemException;
use League\Flysystem\StorageAttributes;
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Mcp\Concerns\UsesAssistantFiles;
use Magicoli\AssistantMcpEngine\Models\Assistant;

#[Name('list_files')]
#[Title('List Files')]
#[Description('List the files and folders of your file space, one folder at a time (the root by default). Your own folder ("own_folder") is the only place you can write; other folders were shared with you, read only.')]
class ListFilesTool extends Tool
{
    use UsesAssistantFiles;

    public function __construct(public ?AssistantUser $user = null, public ?Assistant $assistant = null, public ?Server $server = null)
    {
        $this->dependsOnAssistantFiles();
    }

    public function handle(Request $request): Response
    {
        $path = $this->resolvePath($request->string('path', ''));

        if ($path instanceof Response) {
            return $path;
        }

        $driver = $this->files()->disk()->getDriver();

        try {
            if ($path !== '' && ! $driver->directoryExists($path)) {
                return Response::error("No folder \"{$path}\".");
            }

            $entries = collect($driver->listContents($path, false))
                ->map(fn (StorageAttributes $entry): array => [
                    'path' => trim($entry->path(), '/'),
                    'type' => $entry->isDir() ? 'folder' : 'file',
                    'size' => $entry->isFile() ? $entry->fileSize() : null,
                    'modified' => $entry->lastModified() ? date(DATE_ATOM, $entry->lastModified()) : null,
                ])
                ->sortBy('path', SORT_NATURAL | SORT_FLAG_CASE)
                ->values()
                ->all();
        } catch (FilesystemException $e) {
            return Response::error("Could not list \"{$path}\": {$e->getMessage()}");
        }

        return Response::json(['own_folder' => $this->files()->ownFolder(), 'path' => $path, 'entries' => $entries]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'path' => $schema->string()
                ->description('Folder to list, relative to the root of your file space; empty for the root')
                ->default(''),
        ];
    }
}
