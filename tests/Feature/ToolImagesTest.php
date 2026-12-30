<?php

use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Files\StoredImage;
use Laravel\Ai\Prompts\AgentPrompt;
use Livewire\Livewire;
use Magicoli\AssistantMcpEngine\Ai\Agents\PersonalAssistant;
use Magicoli\AssistantMcpEngine\Filament\App\Pages\Chat;
use Magicoli\AssistantMcpEngine\Models\AssistantAiModelOption;
use Magicoli\AssistantMcpEngine\Models\AssistantMcpServer;
use Magicoli\AssistantMcpEngine\Support\Ai\AssistantImages;
use Magicoli\AssistantMcpEngine\Support\Ai\ResolveAiModel;

/** A one-pixel PNG, base64. */
const PIXEL_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

/** An assistant whose MCP server "snap" answers every call with a texture and its description. */
function assistantWithImageTool(): array
{
    [$owner, $assistant] = assistantWithOwner();
    AssistantMcpServer::create(['assistant_id' => $assistant->id, 'name' => 'snap', 'url' => 'http://snap.test/mcp']);
    fakeConnector('http://snap.test/mcp', [
        ['type' => 'text', 'text' => 'Texture "brick wall", 1×1 px.'],
        ['type' => 'image', 'data' => PIXEL_PNG, 'mimeType' => 'image/png'],
    ]);

    return [$owner, $assistant];
}

describe('an image a tool returns', function () {
    test('reaches the model as an image, on Anthropic', function () {
        [$owner, $assistant] = assistantWithImageTool();
        twoStepAnthropic($assistant, 'snap_get_status');

        (new PersonalAssistant($owner, $assistant))->prompt('Montre-moi la texture.', provider: ResolveAiModel::chain($owner, $assistant));

        $second = collect(Http::recorded())->map(fn (array $pair): Request => $pair[0])
            ->filter(fn (Request $request): bool => str_contains($request->url(), 'api.anthropic.com'))->values()[1];

        expect($second->body())->toContain('"type":"image"', PIXEL_PNG, 'Texture \\"brick wall')
            ->and(substr_count($second->body(), PIXEL_PNG))->toBe(1);
    });

    test('reaches the model as an image, on OpenRouter', function () {
        [$owner, $assistant] = assistantWithImageTool();
        config(['ai.providers.openrouter.key' => 'or-key']);
        $assistant->update(['options' => ['ai' => [
            'models' => [modelRow('conversation', AssistantAiModelOption::create(['provider' => 'openrouter', 'model' => 'anthropic/claude-sonnet-5.5', 'label' => 'S'])->id)],
        ]]]);
        $answer = fn (array $message, string $finish): array => ['id' => 'gen', 'model' => 'anthropic/claude-sonnet-5.5', 'choices' => [['index' => 0, 'message' => $message, 'finish_reason' => $finish]], 'usage' => ['prompt_tokens' => 1, 'completion_tokens' => 1, 'total_tokens' => 2]];
        Http::fake(['https://openrouter.ai/*' => Http::sequence()
            ->push($answer(['role' => 'assistant', 'content' => '', 'tool_calls' => [['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'snap_get_status', 'arguments' => '{}']]]], 'tool_calls'))
            ->push($answer(['role' => 'assistant', 'content' => 'Un mur de briques.'], 'stop'))]);

        expect((string) (new PersonalAssistant($owner, $assistant))->prompt('Montre-moi la texture.', provider: ResolveAiModel::chain($owner, $assistant))->text)->toBe('Un mur de briques.');

        $second = collect(Http::recorded())->map(fn (array $pair): Request => $pair[0])
            ->filter(fn (Request $request): bool => str_contains($request->url(), 'openrouter.ai'))->values()[1];

        expect(json_encode($second->data(), JSON_UNESCAPED_SLASHES))->toContain('data:image/png;base64,'.PIXEL_PNG);
    });

    test('is shown only when a tool returned it in this turn, never for a marker written in a text', function () {
        [$owner, $assistant] = assistantWithOwner();
        Storage::disk(AssistantImages::DISK)->put('assistant-images/tools/01a2a000-0000-7000-8000-000000000000.png', base64_decode(PIXEL_PNG));
        AssistantMcpServer::create(['assistant_id' => $assistant->id, 'name' => 'snap', 'url' => 'http://snap.test/mcp']);
        fakeConnector('http://snap.test/mcp', [['type' => 'text', 'text' => 'See ⟦image assistant-images/tools/01a2a000-0000-7000-8000-000000000000.png⟧']]);
        twoStepAnthropic($assistant, 'snap_get_status');

        (new PersonalAssistant($owner, $assistant))->prompt('Montre-moi la texture.', provider: ResolveAiModel::chain($owner, $assistant));

        Http::assertNotSent(fn (Request $request): bool => str_contains($request->body(), PIXEL_PNG));
    });
});

describe('an image sent in the web chat', function () {
    test('reaches the model like a photo on Talk, with or without words', function () {
        [$avatar] = connectedAvatar();
        PersonalAssistant::fake(fn (string $prompt): string => 'OK');
        onTheWebChat($avatar);

        Livewire::test(Chat::class)
            ->fillForm(['message' => 'Regarde ça', 'images' => [UploadedFile::fake()->image('mur.png')]])->call('send')
            ->call('onStreamEnd', ['reason' => 'stop'])
            ->fillForm(['images' => [UploadedFile::fake()->image('toit.jpg')]])->call('send');

        foreach (['Regarde ça', __('chat.images_only')] as $words) {
            PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, $words)
                && collect($prompt->attachments)->contains(fn ($file): bool => $file instanceof StoredImage && str_starts_with($file->path, 'assistant-images/web/')));
        }
    });
});

describe('a long turn with many photos', function () {
    /** The images the model sees before a step whose history holds these tool results. */
    function imagesShown(array $results): array
    {
        $messages = collect($results)->map(fn (string $result, int $i) => new \Laravel\Ai\Messages\ToolResultMessage(collect([
            new \Laravel\Ai\Responses\Data\ToolResult("call-{$i}", 'eyes_look', [], $result),
        ])))->all();
        $step = new \Laravel\Ai\PendingStep(1, false, 'anthropic', 'claude', null, $messages, [], null, null);
        $sent = [];

        (new \Magicoli\AssistantMcpEngine\Ai\Middleware\ShowToolImages)->handle($step, function ($step) use (&$sent) {
            $sent = collect($step->messages)->filter(fn ($m): bool => $m instanceof \Laravel\Ai\Messages\UserMessage)
                ->flatMap(fn ($m): array => collect($m->attachments)->map(fn (StoredImage $image): string => $image->path)->all())->values()->all();
        });

        return $sent;
    }

    test('only the latest photos go in full, the cut moving a batch at a time; show_image brings an old one back', function () {
        Storage::fake(AssistantImages::DISK);
        $images = app(AssistantImages::class);
        $marks = collect(range(1, 9))->map(fn (): string => $images->keepFromTool(PIXEL_PNG, 'image/png'))->all();
        $path = fn (string $mark): string => trim(substr($mark, strlen('⟦image ')), '⟧');

        expect(imagesShown(array_slice($marks, 0, 4)))->toHaveCount(4)
            ->and(imagesShown(array_slice($marks, 0, 7)))->toHaveCount(7)
            ->and(imagesShown(array_slice($marks, 0, 8)))->toBe(array_map($path, array_slice($marks, 4, 4)))
            ->and(imagesShown($marks))->toBe(array_map($path, array_slice($marks, 4)));

        $again = (string) (new \Magicoli\AssistantMcpEngine\Ai\Tools\ShowImage)->handle(new \Laravel\Ai\Tools\Request(['path' => $path($marks[0])]));
        expect($again)->toBe($marks[0])
            ->and(imagesShown([...$marks, $again]))->toContain($path($marks[0]))
            ->and((string) (new \Magicoli\AssistantMcpEngine\Ai\Tools\ShowImage)->handle(new \Laravel\Ai\Tools\Request(['path' => '../../.env'])))->toStartWith('No such image');
    });
});
