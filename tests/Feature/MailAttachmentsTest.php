<?php

use DirectoryTree\ImapEngine\Testing\FakeFolder;
use Illuminate\Support\Facades\Storage;
use Magicoli\AssistantMcpEngine\Mcp\ToolRegistry;
use Magicoli\AssistantMcpEngine\Mcp\Tools\RequestMailAttachmentUploadTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\SaveMailDraftTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\SendMailMessageTool;

/** The start of a JPEG file, enough for its type to be detected. */
const JPEG_BYTES = "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00";

beforeEach(fn () => Storage::fake('local'));

/** Upload slots for these names, from the tool as an agent calls it. */
function uploadSlots($account, array $filenames): array
{
    return callMailTool(RequestMailAttachmentUploadTool::class, $account, ['filenames' => $filenames]);
}

/** PUTs raw content to an upload URL, like curl -T does. */
function putFile(string $url, string $content)
{
    return test()->call('PUT', $url, [], [], [], ['CONTENT_TYPE' => 'application/octet-stream'], $content);
}

describe('request_mail_attachment_upload', function () {
    test('is offered with the other mail tools', function () {
        $tools = collect(ToolRegistry::tools()->user(($account = mailAccountWith([]))->user)->assistant($account->assistants->first())->get());

        expect($tools->first(fn ($tool): bool => $tool instanceof RequestMailAttachmentUploadTool)?->shouldRegister())->toBeTrue();
    });

    test('gives one signed upload URL per file, under the name the mail will show', function () {
        $result = uploadSlots(mailAccountWith([]), ['../photos/Town hall-mail.jpg', 'Booth.png']);

        expect($result['json']['uploads'])->toHaveCount(2)
            ->and($result['json']['uploads'][0]['filename'])->toBe('Town hall-mail.jpg')
            ->and($result['json']['uploads'][0]['upload_url'])->toContain('signature=')
            ->and($result['json']['method'])->toBe('PUT');
    });
});

describe('the upload URL', function () {
    test('stores an image sent to it', function () {
        $slot = uploadSlots(mailAccountWith([]), ['photo.jpg'])['json']['uploads'][0];

        putFile($slot['upload_url'], JPEG_BYTES)
            ->assertCreated()
            ->assertJson(['id' => $slot['id'], 'filename' => 'photo.jpg', 'content_type' => 'image/jpeg']);
    });

    test('refuses a URL whose signature does not match', function () {
        $slot = uploadSlots(mailAccountWith([]), ['photo.jpg'])['json']['uploads'][0];

        putFile(str_replace('photo.jpg', 'other.jpg', $slot['upload_url']), JPEG_BYTES)->assertForbidden();
    });

    test('refuses a type that is not allowed', function () {
        $slot = uploadSlots(mailAccountWith([]), ['notes.txt'])['json']['uploads'][0];

        putFile($slot['upload_url'], 'plain text')->assertStatus(415);
    });

    test('refuses a file larger than the limit', function () {
        config(['assistant-mcp-engine.mail_attachments.max_file_size' => 10]);
        $slot = uploadSlots(mailAccountWith([]), ['photo.jpg'])['json']['uploads'][0];

        putFile($slot['upload_url'], JPEG_BYTES)->assertStatus(413);
    });
});

describe('attachments in a mail', function () {
    test('a saved draft carries the uploaded files', function () {
        $drafts = new FakeFolder(path: 'Drafts', flags: ['\\Drafts']);
        $account = mailAccountWith([$drafts]);
        $slot = uploadSlots($account, ['Town hall.jpg'])['json']['uploads'][0];
        putFile($slot['upload_url'], JPEG_BYTES)->assertCreated();

        $result = callMailTool(SaveMailDraftTool::class, $account, ['attachments' => [$slot['id']]]);

        expect($result['json']['status'])->toBe('saved')
            ->and($result['json']['attachments'][0])->toMatchArray(['filename' => 'Town hall.jpg', 'content_type' => 'image/jpeg']);

        $attachment = $drafts->messages()->withBody()->find(1)->attachments()[0];
        expect($attachment->filename())->toBe('Town hall.jpg')
            ->and($attachment->contents())->toBe(JPEG_BYTES);
    });

    test('the preview lists them', function () {
        $account = mailAccountWith([]);
        $slot = uploadSlots($account, ['photo.jpg'])['json']['uploads'][0];
        putFile($slot['upload_url'], JPEG_BYTES);

        $result = callMailTool(SendMailMessageTool::class, $account, ['attachments' => [$slot['id']]]);

        expect($result['json']['status'])->toBe('preview')
            ->and($result['json']['attachments'][0]['filename'])->toBe('photo.jpg');
    });

    test('an id never uploaded saves nothing', function () {
        $drafts = new FakeFolder(path: 'Drafts', flags: ['\\Drafts']);
        $account = mailAccountWith([$drafts]);
        $slot = uploadSlots($account, ['photo.jpg'])['json']['uploads'][0];

        $result = callMailTool(SaveMailDraftTool::class, $account, ['attachments' => [$slot['id']]]);

        expect($result['error'])->toBeTrue()
            ->and($result['text'])->toContain('Nothing was saved')
            ->and($drafts->messages()->count())->toBe(0);
    });

    test('another user\'s upload cannot be attached', function () {
        $owner = mailAccountWith([]);
        $slot = uploadSlots($owner, ['photo.jpg'])['json']['uploads'][0];
        putFile($slot['upload_url'], JPEG_BYTES)->assertCreated();

        $result = callMailTool(SaveMailDraftTool::class, mailAccountWith([new FakeFolder(path: 'Drafts')]), ['attachments' => [$slot['id']]]);

        expect($result['error'])->toBeTrue();
    });

    test('files too large together for one message save nothing', function () {
        $account = mailAccountWith([new FakeFolder(path: 'Drafts')]);
        $slots = uploadSlots($account, ['a.jpg', 'b.jpg'])['json']['uploads'];
        foreach ($slots as $slot) {
            putFile($slot['upload_url'], JPEG_BYTES)->assertCreated();
        }
        config(['assistant-mcp-engine.mail_attachments.max_message_size' => strlen(JPEG_BYTES) + 1]);

        $result = callMailTool(SaveMailDraftTool::class, $account, ['attachments' => array_column($slots, 'id')]);

        expect($result['error'])->toBeTrue()->and($result['text'])->toContain('more than');
    });
});
