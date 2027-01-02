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
use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Mcp\Concerns\UsesAssistantFiles;
use Magicoli\AssistantMcpEngine\Models\Assistant;

#[Name('write_file')]
#[Title('Write File')]
#[Description('Write a text file in your own folder or a common folder, creating its folders; an existing file is replaced, Nextcloud keeps its versions. In a common folder, replacing a file already there needs replace.')]
class WriteFileTool extends Tool
{
    use UsesAssistantFiles;

    public function __construct(public ?AssistantUser $user = null, public ?Assistant $assistant = null, public ?Server $server = null)
    {
        $this->dependsOnAssistantFiles();
    }

    public function handle(Request $request): Response
    {
        $path = $this->resolveWritablePath($request->string('path'));

        if ($path instanceof Response) {
            return $path;
        }

        $content = (string) $request->get('content', '');

        $driver = $this->files()->disk()->getDriver();

        try {
            if ($this->files()->isCommon($path) && $request->get('replace') !== true && $driver->fileExists($path)) {
                return Response::error("\"{$path}\" is already there, in a common folder where others may use it: read it first, then either choose another name or call again with replace: true to replace it (Nextcloud keeps its versions).");
            }

            // WebDAV needs the parent folders before the file; local disks make them on the way.
            $driver->createDirectory(dirname($path));
            $driver->write($path, $content);
        } catch (FilesystemException $e) {
            return Response::error("Could not write \"{$path}\": {$e->getMessage()}");
        }

        return Response::json(array_filter(['path' => $path, 'size' => strlen($content), 'link' => $this->files()->link($path)], fn (mixed $value): bool => $value !== null));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'path' => $schema->string()
                ->description('Path of the file, starting with your own folder or a common folder, e.g. "pam/notes/devis.md"')
                ->required(),
            'content' => $schema->string()
                ->description('The whole text of the file')
                ->required(),
            'replace' => $schema->boolean()
                ->description('In a common folder only: true to replace a file that is already there'),
        ];
    }
}
