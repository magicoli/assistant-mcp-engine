<?php

use DirectoryTree\ImapEngine\Testing\FakeFolder;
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
        $tools = collect(ToolRegistry::tools()->user(mailAccountWith([])->user)->get());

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
});
