<?php

use DirectoryTree\ImapEngine\Laravel\Facades\Imap;
use DirectoryTree\ImapEngine\Testing\FakeFolder;
use DirectoryTree\ImapEngine\Testing\FakeMessageQuery;
use Illuminate\Mail\Mailer;
use Illuminate\Support\Facades\Mail;
use Laravel\Mcp\Request;
use Magicoli\AssistantMcpEngine\Mcp\Tools\SaveMailDraftTool;
use Magicoli\AssistantMcpEngine\Mcp\Tools\SendMailMessageTool;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantMailAccount;
use Magicoli\AssistantMcpEngine\Tests\Fixtures\User;

/** An account whose fake mailbox holds the given folders, and an `array` mailer standing in for SMTP. */
function sentCopyAccount(array $folders, array $attributes = []): AssistantMailAccount
{
    $account = AssistantMailAccount::factory()->for(User::factory())->sharedWith(Assistant::factory()->create())->create(['signature' => null, ...$attributes]);

    Imap::fake($account->connectionName(), folders: [new FakeFolder(path: 'INBOX'), ...$folders]);

    return $account;
}

function arrayMailer(): Mailer
{
    $mailer = Mail::mailer('array');
    Mail::shouldReceive('build')->andReturn($mailer);

    return $mailer;
}

/** @return array{error: bool, text: string, json: mixed} */
function sendFrom(AssistantMailAccount $account, array $arguments = [], string $tool = SendMailMessageTool::class): array
{
    $response = (new $tool($account->user, $account->assistants->first()))->handle(new Request([
        'mail_account_id' => $account->id, 'to' => 'list-test+sent-copy@magiiic.com', 'subject' => 'Test', 'body' => 'Hello',
        'confirmed' => true, ...$arguments,
    ]));

    return ['error' => $response->isError(), 'text' => (string) $response->content(), 'json' => json_decode((string) $response->content(), true)];
}

describe('sent copy', function () {
    test('a sent mail is copied to the folder the server flags \Sent, read and identical', function () {
        $mailer = arrayMailer();
        $sent = new FakeFolder(path: 'INBOX.Sent', flags: ['\\HasNoChildren', '\\Sent']);
        $account = sentCopyAccount([new FakeFolder(path: 'Old sent mails'), $sent]);

        $result = sendFrom($account, ['bcc' => 'bea@example.com']);

        $delivered = $mailer->getSymfonyTransport()->messages()->sole();
        $copy = $sent->messages()->withHeaders()->find(1);

        expect($result['json'])->toMatchArray(['status' => 'sent', 'sent' => true, 'saved' => true, 'sent_folder' => 'INBOX.Sent', 'sent_uid' => 1])
            ->and($copy->flags())->toBe(['\\Seen'])
            ->and($copy->messageId())->toBe($delivered->getMessageId())
            ->and($copy->header('Bcc')?->getRawValue())->toBe('bea@example.com');
    });

    test('the account\'s own sent folder wins over the flag', function () {
        arrayMailer();
        $chosen = new FakeFolder(path: 'Envoyés Pam');
        $account = sentCopyAccount([new FakeFolder(path: 'Sent', flags: ['\\Sent']), $chosen], ['sent_folder' => 'Envoyés Pam']);

        expect(sendFrom($account)['json'])->toMatchArray(['saved' => true, 'sent_folder' => 'Envoyés Pam'])
            ->and($chosen->messages()->count())->toBe(1);
    });

    test('no sent folder: sent, but the copy is reported missing in plain words', function () {
        $mailer = arrayMailer();

        $result = sendFrom(sentCopyAccount([new FakeFolder(path: 'Archive')]));

        expect($mailer->getSymfonyTransport()->messages())->toHaveCount(1)
            ->and($result['error'])->toBeFalse()
            ->and($result['json'])->toMatchArray(['status' => 'sent_without_copy', 'sent' => true, 'saved' => false])
            ->and($result['json']['warning'])->toContain('NOT saved')->toContain('Sent');
    });

    test('the server refusing the copy is reported, never hidden', function () {
        arrayMailer();
        $account = sentCopyAccount([new class(path: 'Sent', flags: ['\\Sent']) extends FakeFolder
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

        $result = sendFrom($account);

        expect($result['json'])->toMatchArray(['status' => 'sent_without_copy', 'sent' => true, 'saved' => false])
            ->and($result['json']['warning'])->toContain('NOT saved')->toContain('Quota exceeded');
    });

    test('the tool tells the assistant to report a missing copy', function () {
        expect((new SendMailMessageTool)->description())->toContain('sent_without_copy')
            ->and(config('prompts.tool_discipline'))->toContain('sent_without_copy');
    });
});

describe('always bcc', function () {
    test('every mail of the account goes in bcc to its always_bcc addresses', function () {
        $mailer = arrayMailer();
        $account = sentCopyAccount([new FakeFolder(path: 'Sent', flags: ['\\Sent'])], ['always_bcc' => 'guadeloupe@gites-mosaiques.com']);

        sendFrom($account, ['bcc' => 'bea@example.com, Guadeloupe@gites-mosaiques.com']);

        $envelope = $mailer->getSymfonyTransport()->messages()->sole()->getEnvelope();
        expect(collect($envelope->getRecipients())->map->getAddress()->all())
            ->toBe(['list-test+sent-copy@magiiic.com', 'bea@example.com', 'Guadeloupe@gites-mosaiques.com']);
    });

    test('the preview shows the bcc the mail will carry', function () {
        $account = sentCopyAccount([], ['always_bcc' => 'guadeloupe@gites-mosaiques.com']);

        expect(sendFrom($account, ['confirmed' => false])['json'])
            ->toMatchArray(['status' => 'preview', 'bcc' => 'guadeloupe@gites-mosaiques.com']);
    });

    test('a saved draft keeps the always_bcc address', function () {
        $drafts = new FakeFolder(path: 'Drafts', flags: ['\\Drafts']);
        $account = sentCopyAccount([$drafts], ['always_bcc' => 'guadeloupe@gites-mosaiques.com']);

        sendFrom($account, ['confirmed' => null], SaveMailDraftTool::class);

        expect($drafts->messages()->withHeaders()->find(1)->header('Bcc')?->getRawValue())->toBe('guadeloupe@gites-mosaiques.com');
    });
});
