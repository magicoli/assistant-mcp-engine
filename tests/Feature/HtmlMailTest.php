<?php

use DirectoryTree\ImapEngine\Laravel\Facades\Imap;
use DirectoryTree\ImapEngine\Testing\FakeFolder;
use DirectoryTree\ImapEngine\Testing\FakeMessage;
use Laravel\Mcp\Request;
use Magicoli\AssistantMcpEngine\Mcp\Tools\DeleteMailDraftTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\ReadMailMessageTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\SaveMailDraftTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\SendMailMessageTool;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantMailAccount;
use Magicoli\AssistantMcpEngine\Tests\Fixtures\User;
use Symfony\Component\Mime\Email;

const MARKDOWN_BODY = "Bonjour Marie,\n\nNos gîtes sont **disponibles** :\n\n- Zetoil\n- Violeta\n\n> Arrivée à partir de 16 h\n\n*À bientôt*, voir [le site](https://gites-mosaiques.com).";

/** @return array{0: MailAccount, 1: Assistant, 2: FakeFolder} an account shared with an assistant, its drafts folder faked */
function htmlMailAccount(array $attributes = []): array
{
    $assistant = Assistant::factory()->create();
    $account = AssistantMailAccount::factory()->for(User::factory())->sharedWith($assistant)->create(['signature' => "Olivier\nGîtes Mosaïques", ...$attributes]);
    $drafts = new FakeFolder(path: 'Drafts', flags: ['\\HasNoChildren', '\\Drafts']);
    $template = (new Email)->from('olivier@example.test')->to('x@example.test')->subject('Disponibilités OK 2026')
        ->text('Bonjour, disponible.')
        ->html('<p>Bonjour <b>{prénom}</b>,</p><ul><li>{gîte}</li></ul><blockquote>Arrivée 16 h</blockquote>');

    Imap::fake($account->connectionName(), folders: [
        new FakeFolder(path: 'INBOX', messages: [new FakeMessage(uid: 3, contents: "From: marie@example.test\r\nSubject: Question\r\nMessage-ID: <q1@example.test>\r\n\r\nC'est libre ?")]),
        new FakeFolder(path: 'Modèles', messages: [new FakeMessage(uid: 7, contents: $template->toString())]),
        $drafts,
    ]);

    return [$account, $assistant, $drafts];
}

/** @return array{error: bool, text: string, json: mixed} */
function mailCall(string $tool, AssistantMailAccount $account, Assistant $assistant, array $arguments = []): array
{
    $response = (new $tool($account->user, $assistant))->handle(new Request([
        'mail_account_id' => $account->id, 'to' => 'marie@example.test', 'subject' => 'Disponibilités', 'body' => MARKDOWN_BODY,
        ...$arguments,
    ]));

    return ['error' => $response->isError(), 'text' => (string) $response->content(), 'json' => json_decode((string) $response->content(), true)];
}

describe('a Markdown body', function () {
    test('is saved as HTML with a plain-text part, the signature in both', function () {
        [$account, $assistant, $drafts] = htmlMailAccount();

        $uid = mailCall(SaveMailDraftTool::class, $account, $assistant)['json']['uid'];
        $draft = $drafts->messages()->withHeaders()->withBody()->find($uid);

        expect((string) $draft)->toContain('multipart/alternative')
            ->and($draft->html())->toContain('<strong>disponibles</strong>', '<li>Zetoil</li>', '<blockquote>', '<em>À bientôt</em>', '<a href="https://gites-mosaiques.com">le site</a>', 'Gîtes Mosaïques')
            ->and(str_replace("\r\n", "\n", $draft->text()))->toContain('- Zetoil', '> Arrivée à partir de 16 h', "-- \nOlivier\nGîtes Mosaïques")
            ->and($draft->text())->not->toContain('<li>');
    });

    test('an HTML signature goes as it is in the HTML part, as text in the other', function () {
        [$account, $assistant, $drafts] = htmlMailAccount(['signature' => '<p><b>Olivier</b><br>Gîtes Mosaïques</p>']);

        $draft = $drafts->messages()->withHeaders()->withBody()->find(mailCall(SaveMailDraftTool::class, $account, $assistant)['json']['uid']);

        expect($draft->html())->toContain('<b>Olivier</b><br>Gîtes Mosaïques')
            ->and($draft->text())->toContain('Olivier')->not->toContain('<b>');
    });

    test('raw HTML typed in it is shown, never run', function () {
        [$account, $assistant, $drafts] = htmlMailAccount();

        $draft = $drafts->messages()->withHeaders()->withBody()->find(mailCall(SaveMailDraftTool::class, $account, $assistant, ['body' => 'Hi <script>alert(1)</script>'])['json']['uid']);

        expect($draft->html())->not->toContain('<script>');
    });

    test('the preview says the mail goes out as HTML', function () {
        [$account, $assistant] = htmlMailAccount();

        expect(mailCall(SendMailMessageTool::class, $account, $assistant)['json'])->toMatchArray(['status' => 'preview', 'format' => 'html']);
    });
});

describe('an HTML template', function () {
    test('read_mail_message gives its HTML part when asked', function () {
        [$account, $assistant] = htmlMailAccount();

        $read = json_decode((string) (new ReadMailMessageTool($account->user, $assistant))
            ->handle(new Request(['mail_account_id' => $account->id, 'folder' => 'Modèles', 'uid' => 7, 'include_html' => true]))->content(), true);

        expect($read['html'])->toContain('<b>{prénom}</b>', '<li>{gîte}</li>');
    });

    test('filled in, it is saved as it is, with the signature and a plain-text part', function () {
        [$account, $assistant, $drafts] = htmlMailAccount();
        $filled = '<p>Bonjour <b>Marie</b>,</p><ul><li>Zetoil</li></ul><blockquote>Arrivée 16 h</blockquote>';

        $draft = $drafts->messages()->withHeaders()->withBody()->find(mailCall(SaveMailDraftTool::class, $account, $assistant, ['body' => null, 'html_body' => $filled])['json']['uid']);

        expect($draft->html())->toContain($filled, 'Gîtes Mosaïques')
            ->and($draft->text())->toContain('Marie', 'Zetoil', 'Gîtes Mosaïques')->not->toContain('<li>');
    });

    test('a message needs a body or an HTML body', function () {
        [$account, $assistant] = htmlMailAccount();

        expect(mailCall(SaveMailDraftTool::class, $account, $assistant, ['body' => null])['error'])->toBeTrue();
    });
});

describe('delete_mail_draft', function () {
    test('deletes a draft this assistant saved', function () {
        [$account, $assistant, $drafts] = htmlMailAccount();
        $uid = mailCall(SaveMailDraftTool::class, $account, $assistant)['json']['uid'];

        $result = mailCall(DeleteMailDraftTool::class, $account, $assistant, ['uid' => $uid]);

        expect($result['json'])->toMatchArray(['status' => 'deleted', 'uid' => $uid])
            ->and($drafts->messages()->count())->toBe(0);
    });

    test('refuses a draft saved by another assistant, or by a person', function () {
        [$account, $assistant, $drafts] = htmlMailAccount();
        $other = Assistant::factory()->create();
        $account->assistants()->attach($other);
        $theirs = mailCall(SaveMailDraftTool::class, $account, $other)['json']['uid'];
        $persons = $drafts->messages()->append("From: olivier@example.test\r\nSubject: Mine\r\n\r\nDraft by hand", ['\\Draft']);

        foreach ([$theirs, $persons] as $uid) {
            $result = mailCall(DeleteMailDraftTool::class, $account, $assistant, ['uid' => $uid]);
            expect($result['error'])->toBeTrue()->and($result['text'])->toContain('not saved by this assistant');
        }

        expect($drafts->messages()->count())->toBe(2);
    });

    test('never looks outside the drafts folder', function () {
        [$account, $assistant] = htmlMailAccount();

        $result = mailCall(DeleteMailDraftTool::class, $account, $assistant, ['uid' => 3, 'folder' => 'INBOX']);

        expect($result['error'])->toBeTrue()
            ->and($account->mailbox()->folders()->find('INBOX')->messages()->count())->toBe(1);
    });
});
