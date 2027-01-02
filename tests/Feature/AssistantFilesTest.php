<?php

use Filament\Facades\Filament;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server;
use Magicoli\AssistantMcpEngine\Ai\Agents\PersonalAssistant;
use Magicoli\AssistantMcpEngine\Mcp\ToolGroup;
use Magicoli\AssistantMcpEngine\Mcp\Tools\DeleteFileTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\ListFilesTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\ReadFileTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\ShareToTalkTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\UploadFileTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\WriteFileTool;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantMcpServer;
use Magicoli\AssistantMcpEngine\Support\Ai\AssistantImages;
use Magicoli\AssistantMcpEngine\Support\Ai\ResolveAiModel;
use Magicoli\AssistantMcpEngine\Support\AssistantFiles;
use Magicoli\AssistantMcpEngine\Support\Talk\TalkRoom;
use Magicoli\AssistantMcpEngine\Tests\Fixtures\User;

/**
 * Each assistant's file space is its own Nextcloud account, as Nextcloud shows it: its
 * own folder (named after its slug, writable) plus what is shared with that account
 * (read only here). On disk in tests: <root>/<login>/...
 */
function filesRoot(): string
{
    return storage_path('framework/testing/nextcloud');
}

/** Calls a file tool the way an assistant does; JSON answers come back decoded. */
function callFileTool(string $tool, Assistant $assistant, array $arguments = [], ?Server $server = null): array
{
    $response = (new $tool(User::factory()->create(), $assistant, $server))->handle(new Request($arguments));
    $responses = $response instanceof ResponseFactory ? $response->responses()->all() : [$response];
    $text = (string) $responses[0]->content();

    return ['error' => $responses[0]->isError(), 'text' => $text, 'json' => json_decode($text, true), 'responses' => $responses];
}

beforeEach(function () {
    File::deleteDirectory(filesRoot());
    config(['assistant-mcp-engine.files' => ['driver' => 'local', 'root' => filesRoot()]]);

    File::ensureDirectoryExists(filesRoot().'/pam.molly/pam');
    File::ensureDirectoryExists(filesRoot().'/pam.molly/Gîtes photos');
    File::put(filesRoot().'/pam.molly/Gîtes photos/salon.txt', 'Le salon du gîte');
    File::ensureDirectoryExists(filesRoot().'/gudz.agent/gudz-agent');
    File::put(filesRoot().'/gudz.agent/gudz-agent/secret.md', 'Gudz only');

    $this->pam = Assistant::factory()->create(['name' => 'Pam', 'slug' => 'pam', 'nextcloud_login' => 'pam.molly', 'nextcloud_password' => 'app-password-pam']);
    $this->gudz = Assistant::factory()->create(['name' => 'Gudz Agent', 'slug' => 'gudz-agent', 'nextcloud_login' => 'gudz.agent', 'nextcloud_password' => 'app-password-gudz']);
});

afterEach(fn () => File::deleteDirectory(filesRoot()));

describe('availability', function () {
    test('file tools are inactive without a Nextcloud login, active with one', function (string $tool) {
        $none = Assistant::factory()->create();

        expect((new $tool(null, $none))->isActive())->toBeFalse()
            ->and((new $tool(null, $this->pam))->isActive())->toBeTrue();
    })->with([ListFilesTool::class, ReadFileTool::class, WriteFileTool::class, DeleteFileTool::class, UploadFileTool::class]);

    test('attaching a file in Talk is only there during a Talk turn', function () {
        expect((new ShareToTalkTool(null, $this->pam))->isActive())->toBeFalse();

        app()->instance(TalkRoom::class, new TalkRoom('room-token'));

        expect((new ShareToTalkTool(null, $this->pam))->isActive())->toBeTrue()
            ->and((new ShareToTalkTool(null, Assistant::factory()->create()))->isActive())->toBeFalse();
    });

    test('the file tools link to the profile page, where the Nextcloud account is set', function () {
        $this->actingAs(User::factory()->create());
        Filament::setTenant($this->pam);

        expect(ToolGroup::Files->configUrl())->toEndWith('/app/pam/profile');
    });

    test('the app password is encrypted at rest and never serialized', function () {
        $stored = DB::table('assistants')->where('id', $this->pam->id)->value('nextcloud_password');

        expect($stored)->not->toBe('app-password-pam')
            ->and($this->pam->fresh()->nextcloud_password)->toBe('app-password-pam')
            ->and($this->pam->toArray())->not->toHaveKey('nextcloud_password');
    });
});

describe('own folder', function () {
    test('lists the account root: own folder and shared folders, and names the own folder', function () {
        $result = callFileTool(ListFilesTool::class, $this->pam);

        expect($result['error'])->toBeFalse()
            ->and($result['json']['own_folder'])->toBe('pam/')
            ->and(collect($result['json']['entries'])->pluck('path')->all())->toEqualCanonicalizing(['pam', 'Gîtes photos']);
    });

    test('writes, reads back, lists and deletes a file in its own folder', function () {
        expect(callFileTool(WriteFileTool::class, $this->pam, ['path' => 'pam/notes/devis.md', 'content' => "# Devis\nTrois nuits"])['error'])->toBeFalse()
            ->and(File::get(filesRoot().'/pam.molly/pam/notes/devis.md'))->toBe("# Devis\nTrois nuits");

        $read = callFileTool(ReadFileTool::class, $this->pam, ['path' => 'pam/notes/devis.md']);
        expect($read['json']['text'])->toBe("# Devis\nTrois nuits");

        $list = callFileTool(ListFilesTool::class, $this->pam, ['path' => 'pam/notes']);
        expect(collect($list['json']['entries'])->pluck('path')->all())->toBe(['pam/notes/devis.md']);

        expect(callFileTool(DeleteFileTool::class, $this->pam, ['path' => 'pam/notes/devis.md'])['error'])->toBeFalse()
            ->and(File::exists(filesRoot().'/pam.molly/pam/notes/devis.md'))->toBeFalse();
    });

    test('reading a missing file is an ordinary error', function () {
        expect(callFileTool(ReadFileTool::class, $this->pam, ['path' => 'pam/nothing.md'])['error'])->toBeTrue();
    });
});

describe('shared folders are read only', function () {
    test('reads a file shared with the assistant', function () {
        $read = callFileTool(ReadFileTool::class, $this->pam, ['path' => 'Gîtes photos/salon.txt']);

        expect($read['error'])->toBeFalse()
            ->and($read['json']['text'])->toBe('Le salon du gîte');
    });

    test('refuses to write or delete outside its own folder', function (string $tool, array $arguments) {
        $result = callFileTool($tool, $this->pam, $arguments);

        expect($result['error'])->toBeTrue()
            ->and($result['text'])->toContain('pam/')
            ->and(File::get(filesRoot().'/pam.molly/Gîtes photos/salon.txt'))->toBe('Le salon du gîte')
            ->and(File::exists(filesRoot().'/pam.molly/new.md'))->toBeFalse();
    })->with([
        'write in a shared folder' => [WriteFileTool::class, ['path' => 'Gîtes photos/salon.txt', 'content' => 'changed']],
        'write at the root' => [WriteFileTool::class, ['path' => 'new.md', 'content' => 'x']],
        'write through ..' => [WriteFileTool::class, ['path' => 'pam/../Gîtes photos/salon.txt', 'content' => 'changed']],
        'delete in a shared folder' => [DeleteFileTool::class, ['path' => 'Gîtes photos/salon.txt']],
    ]);
});

describe('common folders', function () {
    beforeEach(function () {
        config(['assistant-mcp-engine.files.common' => ['Team']]);
        File::ensureDirectoryExists(filesRoot().'/pam.molly/Team/scripts');
        File::put(filesRoot().'/pam.molly/Team/scripts/alley.py', 'print("alley")');
    });

    test('the listing names them beside the own folder', function () {
        $result = callFileTool(ListFilesTool::class, $this->pam);

        expect($result['json']['common_folders'])->toBe(['Team/'])
            ->and($result['json']['notice'])->toContain('common_folders');
    });

    test('a new file is written, read back and deleted there', function () {
        expect(callFileTool(WriteFileTool::class, $this->pam, ['path' => 'Team/howto/bake.md', 'content' => 'Bake at 2K'])['error'])->toBeFalse()
            ->and(File::get(filesRoot().'/pam.molly/Team/howto/bake.md'))->toBe('Bake at 2K')
            ->and(callFileTool(DeleteFileTool::class, $this->pam, ['path' => 'Team/howto/bake.md', 'confirm' => true])['error'])->toBeFalse()
            ->and(File::exists(filesRoot().'/pam.molly/Team/howto/bake.md'))->toBeFalse();
    });

    test('a file already there is replaced or deleted only when asked in so many words', function (string $tool, array $arguments, string $flag) {
        $refused = callFileTool($tool, $this->pam, $arguments);

        expect($refused['error'])->toBeTrue()
            ->and($refused['text'])->toContain($flag)
            ->and(File::get(filesRoot().'/pam.molly/Team/scripts/alley.py'))->toBe('print("alley")');

        expect(callFileTool($tool, $this->pam, [...$arguments, $flag => true])['error'])->toBeFalse();
    })->with([
        'write over it' => [WriteFileTool::class, ['path' => 'Team/scripts/alley.py', 'content' => 'mine'], 'replace'],
        'delete it' => [DeleteFileTool::class, ['path' => 'Team/scripts/alley.py'], 'confirm'],
    ]);

    test('the common folder itself and its neighbours stay out of reach', function (array $arguments) {
        expect(callFileTool(WriteFileTool::class, $this->pam, $arguments)['error'])->toBeTrue()
            ->and(File::exists(filesRoot().'/pam.molly/Teams/x.md'))->toBeFalse();
    })->with([
        'a file named like it' => [['path' => 'Team', 'content' => 'x']],
        'a folder that only starts like it' => [['path' => 'Teams/x.md', 'content' => 'x']],
        'out of it through ..' => [['path' => 'Team/../Gîtes photos/salon.txt', 'content' => 'x']],
    ]);

    test('without any in the configuration, such a folder is read only like any shared folder', function () {
        config(['assistant-mcp-engine.files.common' => []]);

        expect(callFileTool(WriteFileTool::class, $this->pam, ['path' => 'Team/new.md', 'content' => 'x'])['error'])->toBeTrue()
            ->and(callFileTool(ListFilesTool::class, $this->pam)['json'])->not->toHaveKey('common_folders');
    });
});

describe('isolation between assistants', function () {
    test('Pam cannot reach Gudz\'s folder', function (string $tool, array $arguments) {
        $result = callFileTool($tool, $this->pam, $arguments);

        expect($result['error'])->toBeTrue()
            ->and($result['text'])->not->toContain('Gudz only')
            ->and(File::get(filesRoot().'/gudz.agent/gudz-agent/secret.md'))->toBe('Gudz only');
    })->with([
        'read through ..' => [ReadFileTool::class, ['path' => '../gudz.agent/gudz-agent/secret.md']],
        'read an absolute path' => [ReadFileTool::class, ['path' => '/gudz.agent/gudz-agent/secret.md']],
        'read by Gudz\'s folder name' => [ReadFileTool::class, ['path' => 'gudz-agent/secret.md']],
        'list through ..' => [ListFilesTool::class, ['path' => '../gudz.agent']],
        'write through ..' => [WriteFileTool::class, ['path' => 'pam/../../gudz.agent/gudz-agent/secret.md', 'content' => 'overwritten']],
        'delete through ..' => [DeleteFileTool::class, ['path' => 'pam/../../gudz.agent/gudz-agent/secret.md']],
    ]);

    test('Gudz sees her own files and not Pam\'s', function () {
        File::put(filesRoot().'/pam.molly/pam/private.md', 'Pam only');

        $list = callFileTool(ListFilesTool::class, $this->gudz);

        expect(collect($list['json']['entries'])->pluck('path')->all())->toBe(['gudz-agent'])
            ->and(callFileTool(ReadFileTool::class, $this->gudz, ['path' => 'gudz-agent/secret.md'])['json']['text'])->toBe('Gudz only');
    });
});

describe('kinds of files', function () {
    test('an image comes back as an image to an MCP client, and as a marker that shows it in the chat', function () {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
        File::put(filesRoot().'/pam.molly/pam/dot.png', $png);

        $mcp = callFileTool(ReadFileTool::class, $this->pam, ['path' => 'pam/dot.png'], Mockery::mock(Server::class));
        $chat = callFileTool(ReadFileTool::class, $this->pam, ['path' => 'pam/dot.png']);

        expect($mcp['error'])->toBeFalse()
            ->and($mcp['responses'])->toHaveCount(2)
            ->and($mcp['responses'][1]->content()->toArray())->toMatchArray(['type' => 'image', 'mimeType' => 'image/png'])
            ->and($chat['error'])->toBeFalse()
            ->and($chat['text'])->toContain('pam/dot.png')
            ->and(app(AssistantImages::class)->namedIn($chat['text']))->toHaveCount(1);
    });

    test('an image of the file space reaches the model in the chat', function () {
        File::put(filesRoot().'/pam.molly/pam/dot.png', base64_decode($png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='));
        [$owner, $assistant] = assistantWithOwner();
        $assistant->update(['nextcloud_login' => 'pam.molly', 'nextcloud_password' => 'app-password-pam']);
        twoStepAnthropic($assistant, 'read_file', ['path' => 'pam/dot.png']);

        (new PersonalAssistant($owner, $assistant))->prompt('Regarde dot.png.', provider: ResolveAiModel::chain($owner, $assistant));

        $second = collect(Http::recorded())->map(fn (array $pair): HttpRequest => $pair[0])
            ->filter(fn (HttpRequest $request): bool => str_contains($request->url(), 'api.anthropic.com'))->values()[1];

        expect($second->body())->toContain('"type":"image"', $png);
    });

    test('an image too large for the models is refused, with its size', function () {
        File::put(filesRoot().'/pam.molly/pam/big.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=').str_repeat("\0", AssistantImages::MAX_BYTES));

        expect(callFileTool(ReadFileTool::class, $this->pam, ['path' => 'pam/big.png']))->toMatchArray(['error' => true])
            ->text->toContain('too large to show (3.6 MB');
    });

    test('other binary files are refused', function () {
        File::put(filesRoot().'/pam.molly/pam/archive.zip', "PK\x03\x04".str_repeat("\0", 30));

        expect(callFileTool(ReadFileTool::class, $this->pam, ['path' => 'pam/archive.zip'])['error'])->toBeTrue();
    });
});

describe('assistant:nextcloud command', function () {
    test('sets the login and reads the app password without echoing it', function () {
        $assistant = Assistant::factory()->create(['slug' => 'designer-speculoos']);

        $this->artisan('assistant:nextcloud', ['assistant' => 'designer-speculoos', 'login' => 'designer.speculoos'])
            ->expectsQuestion('App password', 'app-password-designer')
            ->doesntExpectOutputToContain('app-password-designer')
            ->assertSuccessful();

        expect($assistant->fresh()->nextcloud_login)->toBe('designer.speculoos')
            ->and($assistant->fresh()->nextcloud_password)->toBe('app-password-designer');
    });
});

describe('a file link', function () {
    test('is Nextcloud\'s permanent link to the file, found by its id', function () {
        config(['assistant-mcp-engine.files' => ['driver' => 'webdav', 'url' => 'https://cloud.test']]);
        Http::fake(['cloud.test/remote.php/dav/files/pam.molly/pam/drafts/post.md' => Http::response(
            '<?xml version="1.0"?><d:multistatus xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns"><d:response><d:propstat><d:prop><oc:fileid>4242</oc:fileid></d:prop></d:propstat></d:response></d:multistatus>', 207,
        )]);

        expect(AssistantFiles::for($this->pam)->link('pam/drafts/post.md'))->toBe('https://cloud.test/f/4242');
        Http::assertSent(fn ($request): bool => $request->method() === 'PROPFIND' && str_contains($request->body(), 'oc:fileid'));
    });

    test('is left out when the file space is not on Nextcloud', function () {
        expect(callFileTool(WriteFileTool::class, $this->pam, ['path' => 'pam/drafts/post.md', 'content' => 'Texte'])['json'])->not->toHaveKey('link')
            ->and(AssistantFiles::for($this->pam)->link('pam/drafts/post.md'))->toBeNull();
    });
});

describe('sending a file to a service', function () {
    beforeEach(function () {
        File::put(filesRoot().'/pam.molly/pam/cover.png', 'PNG-BYTES');
        AssistantMcpServer::create(['assistant_id' => $this->pam->id, 'name' => 'wordup', 'url' => 'https://wup.test/mcp', 'token' => 'wup-token', 'enabled' => true]);
        AssistantMcpServer::create(['assistant_id' => $this->gudz->id, 'name' => 'gudzonly', 'url' => 'https://gudz.test/mcp', 'token' => 'gudz-token', 'enabled' => true]);
        Http::preventStrayRequests();
        $this->answer = Http::response(['id' => 12, 'images' => [['id' => 5]]], 201);
        Http::fake(['wup.test/*' => fn () => $this->answer]);
    });

    test('posts the file itself, never through the model, to its server\'s host with that server\'s token', function () {
        $result = callFileTool(UploadFileTool::class, $this->pam, [
            'path' => 'pam/cover.png', 'server' => 'wordup', 'endpoint' => '/api/publications/12/images', 'field' => 'image', 'fields' => ['networks' => ['facebook', 'instagram']],
        ]);

        expect($result['error'])->toBeFalse()->and($result['json'])->toBe(['id' => 12, 'images' => [['id' => 5]]]);

        Http::assertSent(fn (HttpRequest $request): bool => $request->url() === 'https://wup.test/api/publications/12/images'
            && $request->hasHeader('Authorization', 'Bearer wup-token')
            && $request->isMultipart()
            && collect($request->data())->contains(fn (array $part): bool => $part['name'] === 'image' && (string) Utils::streamFor($part['contents']) === 'PNG-BYTES' && $part['filename'] === 'cover.png')
            && collect($request->data())->where('name', 'networks[]')->pluck('contents')->all() === ['facebook', 'instagram']);
    });

    test('the service may be named by one of its tools, as its documentation says "this same server"', function () {
        expect(callFileTool(UploadFileTool::class, $this->pam, ['path' => 'pam/cover.png', 'server' => 'wordup_add_image', 'endpoint' => '/api/publications/12/images'])['error'])->toBeFalse();

        Http::assertSent(fn (HttpRequest $request): bool => $request->url() === 'https://wup.test/api/publications/12/images');
    });

    test('a shared file can be sent too, read only does not matter', function () {
        expect(callFileTool(UploadFileTool::class, $this->pam, ['path' => 'Gîtes photos/salon.txt', 'server' => 'wordup', 'endpoint' => '/api/x'])['error'])->toBeFalse();
    });

    test('refused: another assistant\'s server, another host, a missing file, a path outside its files; nothing sent', function (array $arguments) {
        expect(callFileTool(UploadFileTool::class, $this->pam, [...['path' => 'pam/cover.png', 'server' => 'wordup', 'endpoint' => '/api/x'], ...$arguments])['error'])->toBeTrue();

        Http::assertNothingSent();
    })->with([
        'another assistant\'s server' => [['server' => 'gudzonly']],
        'a full address' => [['endpoint' => 'https://evil.test/api/x']],
        'a protocol-relative address' => [['endpoint' => '//evil.test/api/x']],
        'a missing file' => [['path' => 'pam/none.png']],
        'outside its files' => [['path' => '../gudz.agent/gudz-agent/secret.md']],
    ]);

    test('the service\'s refusal comes back as an error with its answer', function () {
        $this->answer = Http::response(['message' => 'Only jpg, png, webp or gif.'], 422);

        $result = callFileTool(UploadFileTool::class, $this->pam, ['path' => 'pam/cover.png', 'server' => 'wordup', 'endpoint' => '/api/x']);

        expect($result['error'])->toBeTrue()->and($result['text'])->toContain('422', 'Only jpg, png, webp or gif.');
    });
});

describe('attaching a file in Talk', function () {
    beforeEach(function () {
        config(['assistant-mcp-engine.files.url' => 'https://cloud.test']);
        app()->instance(TalkRoom::class, new TalkRoom('room-token'));
        Http::preventStrayRequests();
        $this->room = Http::response(['ocs' => ['meta' => ['status' => 'ok'], 'data' => ['token' => 'room-token']]]);
        $this->share = Http::response(['ocs' => ['meta' => ['status' => 'ok', 'statuscode' => 200], 'data' => ['id' => '41']]]);
        Http::fake([
            'cloud.test/ocs/v2.php/apps/spreed/*' => fn () => $this->room,
            'cloud.test/ocs/v2.php/apps/files_sharing/*' => fn () => $this->share,
        ]);
    });

    test('shares the file into the conversation as her own Nextcloud user, with its caption', function () {
        $result = callFileTool(ShareToTalkTool::class, $this->pam, ['path' => 'pam/cover.png', 'caption' => 'La couverture']);

        expect($result['error'])->toBeFalse()->and($result['text'])->toContain('pam/cover.png');

        Http::assertSent(fn (HttpRequest $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://cloud.test/ocs/v2.php/apps/files_sharing/api/v1/shares'
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('pam.molly:app-password-pam'))
            && $request->hasHeader('OCS-APIRequest', 'true')
            && $request['shareType'] === 10
            && $request['shareWith'] === 'room-token'
            && $request['path'] === '/pam/cover.png'
            && json_decode($request['talkMetaData'], true) === ['caption' => 'La couverture']);
    });

    test('a shared file goes too, and no caption sends no meta data', function () {
        expect(callFileTool(ShareToTalkTool::class, $this->pam, ['path' => 'Gîtes photos/salon.txt'])['error'])->toBeFalse();

        Http::assertSent(fn (HttpRequest $request): bool => $request->method() === 'POST' && $request['path'] === '/Gîtes photos/salon.txt' && ! isset($request['talkMetaData']));
    });

    test('her account outside the conversation is said plainly, and nothing is shared', function () {
        $this->room = Http::response(['ocs' => ['meta' => ['status' => 'failure', 'statuscode' => 404], 'data' => []]], 404);

        $result = callFileTool(ShareToTalkTool::class, $this->pam, ['path' => 'pam/cover.png']);

        expect($result['error'])->toBeTrue()->and($result['text'])->toContain('pam.molly')->toContain('not a participant');

        Http::assertNotSent(fn (HttpRequest $request): bool => str_contains($request->url(), 'files_sharing'));
    });

    test('Nextcloud\'s refusal is passed on', function () {
        $this->share = Http::response(['ocs' => ['meta' => ['status' => 'failure', 'statuscode' => 404, 'message' => 'Wrong path, file/folder does not exist'], 'data' => []]], 404);

        $result = callFileTool(ShareToTalkTool::class, $this->pam, ['path' => 'pam/none.png']);

        expect($result['error'])->toBeTrue()->and($result['text'])->toContain('Wrong path, file/folder does not exist');
    });

    test('a path outside its files is refused before anything is sent', function () {
        expect(callFileTool(ShareToTalkTool::class, $this->pam, ['path' => '../gudz.agent/gudz-agent/secret.md'])['error'])->toBeTrue();

        Http::assertNothingSent();
    });
});
