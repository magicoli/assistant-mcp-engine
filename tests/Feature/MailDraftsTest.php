<?php

use DirectoryTree\ImapEngine\Testing\FakeFolder;
use DirectoryTree\ImapEngine\Testing\FakeMessage;
use DirectoryTree\ImapEngine\Testing\FakeMessageQuery;
use Magicoli\AssistantMcpEngine\Mcp\ToolRegistry;
use Magicoli\AssistantMcpEngine\Mcp\Tools\SaveMailDraftTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\SendMailMessageTool;

describe('send_mail_message without confirmation', function () {
    test('says it is a preview, saved nowhere and not sent', function () {
        $result = callMailTool(SendMailMessageTool::class, mailAccountWith([]));

        expect($result['json'])
            ->toMatchArray(['status' => 'preview', 'saved' => false, 'sent' => false])
            ->and($result['json']['note'])->toContain('nothing was saved')
            ->and($result['json']['body'])->toContain('Cheers, Jamie');
    });

    test('its description never calls the preview a draft', function () {
        $description = (new SendMailMessageTool)->description();

        expect($description)->toContain('preview')->toContain('save_mail_draft')
            ->not->toContain('returns the fully composed draft');
    });
});

describe('save_mail_draft', function () {
    test('is offered with the other mail tools', function () {
        $tools = collect(ToolRegistry::tools()->user(($account = mailAccountWith([]))->user)->assistant($account->assistants->first())->get());

        expect($tools->first(fn ($tool): bool => $tool instanceof SaveMailDraftTool)?->shouldRegister())->toBeTrue();
    });

    test('saves a threaded reply in the folder the server flags as drafts, and says where', function () {
        $drafts = new FakeFolder(path: 'INBOX.Brouillons', flags: ['\\HasNoChildren', '\\Drafts']);
        $account = mailAccountWith([new FakeFolder(path: 'INBOX.Drafts-old'), $drafts]);

        $result = callMailTool(SaveMailDraftTool::class, $account, ['reply_to_uid' => 3]);

        expect($result['json'])->toMatchArray(['status' => 'saved', 'saved' => true, 'sent' => false, 'folder' => 'INBOX.Brouillons', 'uid' => 1]);

        $saved = $drafts->messages()->withHeaders()->withBody()->find(1);
        expect($saved->flags())->toContain('\\Draft')
            ->and($saved->header('In-Reply-To')?->getValue())->toContain('abc123@example.com')
            ->and($saved->text())->toContain('Very well.')->toContain('Cheers, Jamie')->toContain('> How are you?');
    });

    test('the account\'s own drafts folder comes first', function () {
        $chosen = new FakeFolder(path: 'Mes brouillons');
        $account = mailAccountWith([new FakeFolder(path: 'Drafts', flags: ['\\Drafts']), $chosen], ['drafts_folder' => 'Mes brouillons']);

        expect(callMailTool(SaveMailDraftTool::class, $account)['json']['folder'])->toBe('Mes brouillons')
            ->and($chosen->messages()->count())->toBe(1);
    });

    test('a folder named like drafts is used when none is flagged', function () {
        $account = mailAccountWith([new FakeFolder(path: 'Archive'), new FakeFolder(path: 'Drafts')]);

        expect(callMailTool(SaveMailDraftTool::class, $account)['json']['folder'])->toBe('Drafts');
    });

    test('without a drafts folder, it says plainly that nothing was saved', function () {
        $result = callMailTool(SaveMailDraftTool::class, mailAccountWith([new FakeFolder(path: 'Archive')]));

        expect($result['error'])->toBeTrue()
            ->and($result['text'])->toContain('NOT saved');
    });

    test('the server refusing the message is an error, never a saved draft', function () {
        $account = mailAccountWith([new class(path: 'Drafts', flags: ['\\Drafts']) extends FakeFolder
        {
            public function messages(): FakeMessageQuery
            {
                return new class($this) extends FakeMessageQuery
                {
                    public function append(string $message, mixed $flags = null): int
                    {
                        throw new RuntimeException('NO [OVERQUOTA] Quota exceeded');
                    }
                };
            }
        }]);

        $result = callMailTool(SaveMailDraftTool::class, $account);

        expect($result['error'])->toBeTrue()
            ->and($result['text'])->toContain('NOT saved')->toContain('Quota exceeded');
    });

    test('a folder name that does not exist is an error', function () {
        $result = callMailTool(SaveMailDraftTool::class, mailAccountWith([new FakeFolder(path: 'Drafts')]), ['folder' => 'Nowhere']);

        expect($result['error'])->toBeTrue()->and($result['text'])->toContain('NOT saved');
    });

    test('the draft keeps every recipient, the hidden ones too', function () {
        $drafts = new FakeFolder(path: 'Drafts', flags: ['\\Drafts']);
        callMailTool(SaveMailDraftTool::class, mailAccountWith([$drafts]), ['cc' => 'carl@example.com', 'bcc' => 'bea@example.com,ben@example.com']);

        $saved = $drafts->messages()->withHeaders()->find(1);
        expect($saved->header('To')?->getRawValue())->toBe('maria@example.com')
            ->and($saved->header('Cc')?->getRawValue())->toBe('carl@example.com')
            ->and($saved->header('Bcc')?->getRawValue())->toBe('bea@example.com, ben@example.com');
    });

    test('a reply continues the thread of the message it answers', function () {
        $drafts = new FakeFolder(path: 'Drafts', flags: ['\\Drafts']);
        $account = mailAccountWith([$drafts, new FakeFolder(path: 'Thread', messages: [
            new FakeMessage(uid: 8, contents: "From: maria@example.com\r\nSubject: Re: Question\r\nMessage-ID: <third@example.com>\r\nReferences: <first@example.com> <second@example.com>\r\n\r\nAnd now?"),
        ])]);

        callMailTool(SaveMailDraftTool::class, $account, ['reply_to_uid' => 8, 'reply_to_folder' => 'Thread']);

        $saved = $drafts->messages()->withHeaders()->find(1);
        expect($saved->header('In-Reply-To')?->getRawValue())->toBe('<third@example.com>')
            ->and(preg_replace('/\s+/', ' ', $saved->header('References')?->getRawValue()))->toBe('<first@example.com> <second@example.com> <third@example.com>');
    });

    test('the signature appears once, even when the body already carries it', function (string $body) {
        $drafts = new FakeFolder(path: 'Drafts', flags: ['\\Drafts']);
        callMailTool(SaveMailDraftTool::class, mailAccountWith([$drafts]), ['body' => $body]);

        expect(substr_count($drafts->messages()->withBody()->find(1)->text(), 'Cheers, Jamie'))->toBe(1);
    })->with(['plain body' => 'Very well.', 'body with the signature' => "Very well.\n\n-- \nCheers, Jamie"]);

    test('its description says which call saves a draft, the other which one does not', function () {
        expect((new SaveMailDraftTool)->description())->toContain('Save an email as a draft')->toContain('Nothing is sent')
            ->and(callMailTool(SendMailMessageTool::class, mailAccountWith([]))['json']['note'])->toContain('nothing was saved anywhere');
    });
});
