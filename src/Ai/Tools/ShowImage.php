<?php

namespace Magicoli\AssistantMcpEngine\Ai\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Magicoli\AssistantMcpEngine\Support\Ai\AssistantImages;
use Stringable;

/** Shows again a photo a tool returned, by the path in its ⟦image …⟧ mark (see ShowToolImages). */
class ShowImage implements Tool
{
    public function name(): string
    {
        return 'show_image';
    }

    public function description(): Stringable|string
    {
        return (string) config('prompts.show_image');
    }

    public function schema(JsonSchema $schema): array
    {
        return ['path' => $schema->string()->description('The path in the image mark, e.g. assistant-images/tools/….jpg.')->required()];
    }

    public function handle(Request $request): Stringable|string
    {
        $path = trim((string) $request->string('path'), " ⟦⟧");
        $path = preg_replace('/^image\s+/', '', $path) ?? $path;

        return app(AssistantImages::class)->again($path) ?? 'No such image: give the path from an ⟦image …⟧ mark.';
    }
}
