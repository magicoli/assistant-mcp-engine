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

#[Name('delete_file')]
#[Title('Delete File')]
#[Description('Delete one file of your own folder or a common folder; it goes to Nextcloud\'s trash. In a common folder, it needs confirm.')]
class DeleteFileTool extends Tool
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

        $driver = $this->files()->disk()->getDriver();

        try {
            if (! $driver->fileExists($path)) {
                return Response::error("No file \"{$path}\".");
            }

            if ($this->files()->isCommon($path) && $request->get('confirm') !== true) {
                return Response::error("\"{$path}\" is in a common folder where others may use it: delete it only if nobody needs it any more, by calling again with confirm: true.");
            }

            $driver->delete($path);
        } catch (FilesystemException $e) {
            return Response::error("Could not delete \"{$path}\": {$e->getMessage()}");
        }

        return Response::json(['deleted' => $path]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'path' => $schema->string()
                ->description('Path of the file, starting with your own folder or a common folder')
                ->required(),
            'confirm' => $schema->boolean()
                ->description('In a common folder only: true to delete it, once you know nobody needs it'),
        ];
    }
}
