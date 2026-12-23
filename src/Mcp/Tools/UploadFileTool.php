<?php

namespace Magicoli\AssistantMcpEngine\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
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
use Magicoli\AssistantMcpEngine\Models\AssistantMcpServer;

/**
 * Sends a file of the assistant's file space to one of its MCP servers' own web address, as a
 * multipart upload signed like that server: the file goes from storage to the service, never through
 * the model.
 */
#[Name('upload_file')]
#[Title('Upload File')]
#[Description('Send a file of your file space to a service you are connected to (one of your MCP servers), at the address that service documents, e.g. an image for a publication. The file never passes through you.')]
class UploadFileTool extends Tool
{
    use UsesAssistantFiles;

    public const MAX_BYTES = 50 * 1024 * 1024;

    /** Characters of the service's answer passed on. */
    private const MAX_ANSWER = 20_000;

    public function __construct(public ?AssistantUser $user = null, public ?Assistant $assistant = null, public ?Server $server = null)
    {
        $this->dependsOnAssistantFiles();
    }

    public function handle(Request $request): Response
    {
        $path = $this->resolvePath($request->string('path'));

        if ($path instanceof Response) {
            return $path;
        }

        $name = $request->string('server')->toString();
        $services = $this->assistant->mcpServers()->where('enabled', true)->get();
        $service = $services->firstWhere('name', $name)
            ?? $services->first(fn (AssistantMcpServer $server): bool => str_starts_with($name, $server->toolPrefix()));

        if ($service === null) {
            $known = $services->pluck('name')->implode(', ');

            return Response::error("No service \"{$name}\" among yours".($known !== '' ? " ({$known})." : '.'));
        }

        $endpoint = $request->string('endpoint')->toString();

        if (! str_starts_with($endpoint, '/') || str_starts_with($endpoint, '//')) {
            return Response::error("The endpoint is a path on {$service->origin()}, starting with \"/\", e.g. \"/api/items/12/files\".");
        }

        $driver = $this->files()->disk()->getDriver();

        try {
            if ($path === '' || ! $driver->fileExists($path)) {
                return Response::error("No file \"{$path}\".");
            }

            if ($driver->fileSize($path) > self::MAX_BYTES) {
                return Response::error("\"{$path}\" is too large to send (at most ".(self::MAX_BYTES / 1024 / 1024).' MB).');
            }

            $stream = $driver->readStream($path);
        } catch (FilesystemException $e) {
            return Response::error("Could not read \"{$path}\": {$e->getMessage()}");
        }

        $http = Http::timeout(120)->acceptJson()->attach($request->string('field', 'file')->toString() ?: 'file', $stream, basename($path));

        foreach ((array) $request->get('fields', []) as $key => $value) {
            foreach (is_array($value) ? $value : [$value] as $each) {
                $http = $http->attach(is_array($value) ? "{$key}[]" : (string) $key, (string) $each);
            }
        }

        if (($authorization = $service->authorization()) !== null) {
            $http = $http->withHeaders(['Authorization' => $authorization]);
        }

        try {
            $response = $http->post($service->origin().$endpoint);
        } catch (ConnectionException $e) {
            return Response::error("Could not reach {$service->origin()}: {$e->getMessage()}");
        }

        $answer = Str::limit($response->body(), self::MAX_ANSWER);

        return $response->successful()
            ? Response::text($answer !== '' ? $answer : "Sent \"{$path}\" ({$response->status()}).")
            : Response::error("{$service->name} refused \"{$path}\" ({$response->status()}): {$answer}");
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'path' => $schema->string()
                ->description('Path of the file, as list_files gives it')
                ->required(),
            'server' => $schema->string()
                ->description('The service, by the name that starts its tools ("wordup" for wordup_add_image), or one of its tool names')
                ->required(),
            'endpoint' => $schema->string()
                ->description('The path the service documents for uploads, e.g. "/api/publications/12/images"')
                ->required(),
            'field' => $schema->string()
                ->description('The form field the file goes in, as the service documents it; "file" by default'),
            'fields' => $schema->object()
                ->description('Other form fields, a list for a repeated field, e.g. {"networks": ["facebook"]}'),
        ];
    }
}
