<?php

use DirectoryTree\ImapEngine\Laravel\Facades\Imap;
use DirectoryTree\ImapEngine\Testing\FakeFolder;
use DirectoryTree\ImapEngine\Testing\FakeMessage;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Laravel\Mcp\Request;
use Magicoli\AssistantMcpEngine\Mcp\Tools\SaveMailDraftTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\SendMailMessageTool;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantMailAccount;
use Magicoli\AssistantMcpEngine\Tests\Fixtures\User;

/** Each Nextcloud account's root, the local stand-in for its WebDAV space. */
function attachmentsRoot(): string
{
    return storage_path('framework/testing/nextcloud-attachments');
}

/** Pam's mail account, with an inbox holding one message to reply to, a drafts and a sent folder. */
function pamMailAccount(Assistant $pam): AssistantMailAccount
{
    $account = AssistantMailAccount::factory()->for(User::factory())->sharedWith($pam)->create(['signature' => 'Pam']);

    Imap::fake($account->connectionName(), folders: [
        new FakeFolder(path: 'INBOX', messages: [
            new FakeMessage(uid: 3, contents: "From: maria@example.com\r\nSubject: RIB\r\nMessage-ID: <abc123@example.com>\r\n\r\nPouvez-vous m'envoyer votre RIB ?"),
        ]),
        new FakeFolder(path: 'Drafts', flags: ['\\Drafts']),
        new FakeFolder(path: 'Sent', flags: ['\\Sent']),
    ]);

    return $account;
}

/** @return array{error: bool, text: string, json: mixed} */
function mailWithAttachments(string $tool, AssistantMailAccount $account, Assistant $assistant, array $arguments = []): array
{
    $response = (new $tool($account->user, $assistant))->handle(new Request([
        'mail_account_id' => $account->id, 'to' => 'maria@example.com', 'subject' => 'Re: RIB', 'body' => 'Voici notre **RIB**.',
        ...$arguments,
    ]));

    return ['error' => $response->isError(), 'text' => (string) $response->content(), 'json' => json_decode((string) $response->content(), true)];
}

beforeEach(function () {
    File::deleteDirectory(attachmentsRoot());
    config(['assistant-mcp-engine.files' => ['driver' => 'local', 'root' => attachmentsRoot()]]);

    File::ensureDirectoryExists(attachmentsRoot().'/pam.molly/pam');
    File::put(attachmentsRoot().'/pam.molly/pam/RIB Gîtes Mosaïques.pdf', "%PDF-1.4\n%fake rib\n");
    File::ensureDirectoryExists(attachmentsRoot().'/pam.molly/Gîtes photos');
    File::put(attachmentsRoot().'/pam.molly/Gîtes photos/salon.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
    File::ensureDirectoryExists(attachmentsRoot().'/gudz.agent/gudz-agent');
    File::put(attachmentsRoot().'/gudz.agent/gudz-agent/secret.md', 'Gudz only');

    $this->pam = Assistant::factory()->create(['slug' => 'pam', 'nextcloud_login' => 'pam.molly', 'nextcloud_password' => 'app-password-pam']);
    $this->account = pamMailAccount($this->pam);
});

afterEach(fn () => File::deleteDirectory(attachmentsRoot()));

test('the preview lists each attachment with its name, type and size, and sends nothing', function () {
    $result = mailWithAttachments(SendMailMessageTool::class, $this->account, $this->pam, [
        'attachments' => ['pam/RIB Gîtes Mosaïques.pdf', 'Gîtes photos/salon.png'],
    ]);

    expect($result['json'])->toMatchArray(['status' => 'preview', 'sent' => false])
        ->and($result['json']['attachments'])->toBe([
            ['filename' => 'RIB Gîtes Mosaïques.pdf', 'content_type' => 'application/pdf', 'size' => '19 B', 'path' => 'pam/RIB Gîtes Mosaïques.pdf'],
            ['filename' => 'salon.png', 'content_type' => 'image/png', 'size' => '70 B', 'path' => 'Gîtes photos/salon.png'],
        ]);
});

test('a draft keeps each file with its own name and type, in a threaded reply with an HTML body', function () {
    $result = mailWithAttachments(SaveMailDraftTool::class, $this->account, $this->pam, [
        'html_body' => '<html><body><p>Voici notre RIB.</p></body></html>', 'body' => null,
        'reply_to_uid' => 3, 'attachments' => ['pam/RIB Gîtes Mosaïques.pdf', 'Gîtes photos/salon.png'],
    ]);

    $saved = $this->account->mailbox()->folders()->find('Drafts')->messages()->withHeaders()->withBody()->find($result['json']['uid']);
    $attachments = collect($saved->attachments());

    expect($result['json'])->toMatchArray(['status' => 'saved', 'attachments' => [
        ['filename' => 'RIB Gîtes Mosaïques.pdf', 'content_type' => 'application/pdf', 'size' => '19 B', 'path' => 'pam/RIB Gîtes Mosaïques.pdf'],
        ['filename' => 'salon.png', 'content_type' => 'image/png', 'size' => '70 B', 'path' => 'Gîtes photos/salon.png'],
    ]])
        ->and($saved->header('In-Reply-To')?->getValue())->toContain('abc123@example.com')
        ->and($saved->html())->toContain('Voici notre RIB.')
        ->and($attachments->map(fn ($attachment): array => [$attachment->filename(), $attachment->contentType()])->all())->toBe([
            ['RIB Gîtes Mosaïques.pdf', 'application/pdf'],
            ['salon.png', 'image/png'],
        ])
        ->and($attachments->first()->contents())->toBe("%PDF-1.4\n%fake rib\n");
});

test('a confirmed send carries the attachments with a Markdown body', function () {
    $array = Mail::mailer('array');
    Mail::shouldReceive('build')->once()->andReturn($array);

    $result = mailWithAttachments(SendMailMessageTool::class, $this->account, $this->pam, [
        'attachments' => ['pam/RIB Gîtes Mosaïques.pdf'], 'confirmed' => true,
    ]);

    $sent = $array->getSymfonyTransport()->messages()->sole()->getOriginalMessage();

    expect($result['json'])->toMatchArray(['status' => 'sent', 'attachments' => [
        ['filename' => 'RIB Gîtes Mosaïques.pdf', 'content_type' => 'application/pdf', 'size' => '19 B', 'path' => 'pam/RIB Gîtes Mosaïques.pdf'],
    ]])
        ->and($sent->getHtmlBody())->toContain('<strong>RIB</strong>')
        ->and(collect($sent->getAttachments())->map(fn ($part): array => [$part->getFilename(), $part->getMediaType().'/'.$part->getMediaSubtype(), $part->getBody()])->all())
        ->toBe([['RIB Gîtes Mosaïques.pdf', 'application/pdf', "%PDF-1.4\n%fake rib\n"]]);
});

test('a file outside the file space, in another assistant\'s folder or missing is refused, nothing saved', function (string $path) {
    $result = mailWithAttachments(SaveMailDraftTool::class, $this->account, $this->pam, ['attachments' => [$path]]);

    expect($result['error'])->toBeTrue()
        ->and($result['text'])->toContain($path, 'Nothing was')
        ->and($this->account->mailbox()->folders()->find('Drafts')->messages()->count())->toBe(0);
})->with([
    'outside' => '../gudz.agent/gudz-agent/secret.md',
    'another assistant' => 'gudz-agent/secret.md',
    'missing' => 'pam/nope.pdf',
]);

test('more than 20 MB of attachments in one mail is refused, nothing sent or saved', function () {
    $big = fopen(attachmentsRoot().'/pam.molly/pam/video.mp4', 'w');
    ftruncate($big, 21 * 1024 * 1024);
    fclose($big);

    $result = mailWithAttachments(SaveMailDraftTool::class, $this->account, $this->pam, ['attachments' => ['pam/video.mp4']]);

    expect($result['error'])->toBeTrue()
        ->and($result['text'])->toContain('21', '20 MB', 'Nothing was')
        ->and($this->account->mailbox()->folders()->find('Drafts')->messages()->count())->toBe(0);
});

test('an assistant without a file space cannot attach files', function () {
    $bare = Assistant::factory()->create();
    $account = pamMailAccount($bare);

    $result = mailWithAttachments(SendMailMessageTool::class, $account, $bare, ['attachments' => ['pam/RIB Gîtes Mosaïques.pdf']]);

    expect($result['error'])->toBeTrue()->and($result['text'])->toContain('no file space');
});
