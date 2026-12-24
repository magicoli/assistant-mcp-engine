<?php

use DirectoryTree\ImapEngine\Connection\ImapConnection;
use DirectoryTree\ImapEngine\Connection\Streams\FakeStream;
use DirectoryTree\ImapEngine\Laravel\ImapManager;
use DirectoryTree\ImapEngine\Mailbox;
use Magicoli\AssistantMcpEngine\Models\AssistantMailAccount;

/** A mailbox of $account logged in over a fake stream, kept by the IMAP manager as a long-running worker keeps it. */
function connectedMailbox(AssistantMailAccount $account): array
{
    $stream = new FakeStream;
    $stream->open();
    $stream->feed(['* OK ready', 'TAG1 OK LOGIN completed']);

    $mailbox = new Mailbox(['host' => 'imap.test', 'username' => 'user', 'password' => 'secret']);
    $mailbox->connect(new ImapConnection($stream));
    app(ImapManager::class)->swap($account->connectionName(), $mailbox);

    return [$mailbox, $stream];
}

describe('a kept mail connection', function () {
    test('is reused while the server still answers', function () {
        $account = AssistantMailAccount::factory()->create();
        [$mailbox, $stream] = connectedMailbox($account);
        $stream->feed('TAG2 OK NOOP completed');

        expect($account->mailbox())->toBe($mailbox);
        $stream->assertWritten('TAG2 NOOP');
    });

    test('is replaced by a new one once the server closed it', function () {
        $account = AssistantMailAccount::factory()->create();
        [$mailbox, $stream] = connectedMailbox($account);
        $stream->setMeta('eof', true);

        $fresh = $account->mailbox();

        expect($fresh)->not->toBe($mailbox)
            ->and($fresh->connected())->toBeFalse()
            ->and($mailbox->connected())->toBeFalse()
            ->and($account->mailbox())->toBe($fresh);
    });
});
