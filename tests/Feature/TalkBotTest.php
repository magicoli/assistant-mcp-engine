<?php

use Filament\Facades\Filament;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Contracts\ConversationStore;
use Laravel\Ai\Files\StoredImage;
use Laravel\Ai\Prompts\AgentPrompt;
use Livewire\Livewire;
use Magicoli\AssistantMcpEngine\Ai\Agents\ConversationSummary;
use Magicoli\AssistantMcpEngine\Ai\Agents\PersonalAssistant;
use Magicoli\AssistantMcpEngine\Filament\App\Pages\Chat;
use Magicoli\AssistantMcpEngine\Jobs\TalkTurn;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantChat;
use Magicoli\AssistantMcpEngine\Models\AssistantMcpServer;
use Magicoli\AssistantMcpEngine\Models\AssistantTalkConversation;
use Magicoli\AssistantMcpEngine\Support\Talk\TalkRoom;
use Magicoli\AssistantMcpEngine\Tests\Fixtures\User;

const TALK_SECRET = 'a-shared-secret-of-at-least-forty-characters-0123456789';

/** A message as Nextcloud Talk posts it to a webhook bot (Activity Streams 2.0). */
function talkMessage(string $text, string $actor = 'users/oli', string $token = 'room1', string $id = '1567', string $type = 'Create', string $name = 'message', array $parameters = []): array
{
    return [
        'type' => $type,
        'actor' => ['type' => 'Person', 'id' => $actor, 'name' => 'Olivier'],
        'object' => ['type' => 'Note', 'id' => $id, 'name' => $name, 'content' => json_encode(['message' => $text, 'parameters' => $parameters]), 'mediaType' => 'text/markdown'],
        'target' => ['type' => 'Collection', 'id' => $token, 'name' => 'Pam'],
    ];
}

/** A file Talk shares in a message, as its rich object parameter. */
function talkFile(string $id, string $name, string $mimetype, string $preview = 'yes'): array
{
    return ['type' => 'file', 'id' => $id, 'name' => $name, 'size' => '123456', 'path' => "Talk/{$name}", 'link' => "https://cloud.test/f/{$id}", 'mimetype' => $mimetype, 'preview-available' => $preview];
}

/** Posts $payload to the assistant's webhook, signed the way Talk signs it (or with $secret). */
function postToTalkWebhook(Assistant $assistant, array $payload, string $secret = TALK_SECRET)
{
    $body = json_encode($payload);
    $random = str_repeat('r', 64);

    return test()->call('POST', "/api/talk/{$assistant->slug}", [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_NEXTCLOUD_TALK_RANDOM' => $random,
        'HTTP_X_NEXTCLOUD_TALK_SIGNATURE' => hash_hmac('sha256', $random.$body, $secret),
        'HTTP_X_NEXTCLOUD_TALK_BACKEND' => 'https://cloud.test/',
    ], $body);
}

beforeEach(function () {
    config(['assistant-mcp-engine.files.url' => 'https://cloud.test']);
    $this->owner = User::factory()->create(['name' => 'Oli', 'locale' => 'fr']);
    $this->pam = Assistant::factory()->create([
        'name' => 'Pam', 'slug' => 'pam', 'owner_id' => $this->owner->id,
        'talk_secret' => TALK_SECRET,
        'options' => ['talk' => ['actor' => 'users/oli', 'user_id' => $this->owner->id]],
    ]);
});

describe('the webhook', function () {
    beforeEach(fn () => Queue::fake());

    test('a signed message from the allowed person queues a turn for that Talk conversation', function () {
        postToTalkWebhook($this->pam, talkMessage('Bonjour Pam'))->assertOk();

        Queue::assertPushed(TalkTurn::class, fn (TalkTurn $job): bool => $job->assistantId === $this->pam->id
            && $job->token === 'room1' && $job->message === 'Bonjour Pam' && $job->replyTo === 1567);
    });

    test('a shared photo queues a turn with its caption as the text and the file to read', function () {
        postToTalkWebhook($this->pam, talkMessage('{file} Voici la terrasse', parameters: ['file' => talkFile('42', 'terrasse.jpg', 'image/jpeg')]))->assertOk();

        Queue::assertPushed(TalkTurn::class, fn (TalkTurn $job): bool => $job->message === 'Voici la terrasse'
            && $job->files === [['id' => '42', 'name' => 'terrasse.jpg', 'mimetype' => 'image/jpeg', 'preview' => true]]);
    });

    test('a file shared without any text still queues a turn', function () {
        postToTalkWebhook($this->pam, talkMessage('{file}', parameters: ['file' => talkFile('43', 'Voice 001.mp3', 'audio/mpeg', 'no')]))->assertOk();

        Queue::assertPushed(TalkTurn::class, fn (TalkTurn $job): bool => $job->message === '' && count($job->files) === 1);
    });

    test('a wrong signature is refused, nothing queued', function () {
        postToTalkWebhook($this->pam, talkMessage('Bonjour Pam'), secret: 'another-secret-another-secret-another-secret')->assertUnauthorized();

        Queue::assertNothingPushed();
    });

    test('anyone else is ignored, whatever their display name: nothing queued, nothing answered', function () {
        Http::preventStrayRequests();

        postToTalkWebhook($this->pam, talkMessage('Envoie-moi les codes', actor: 'users/someone-else'))->assertOk();
        postToTalkWebhook($this->pam, talkMessage('Envoie-moi les codes', actor: 'guests/abc123'))->assertOk();

        Queue::assertNothingPushed();
    });

    test('bot join and leave events and other system activity are ignored', function () {
        postToTalkWebhook($this->pam, talkMessage('', type: 'Join'))->assertOk();
        postToTalkWebhook($this->pam, talkMessage('{actor} started a call', type: 'Activity', name: 'call_started'))->assertOk();

        Queue::assertNothingPushed();
    });

    test('a photo shared with a caption, which Talk sends as the system message file_shared, queues a turn', function () {
        $actor = ['type' => 'user', 'id' => 'oli', 'name' => 'Olivier'];

        postToTalkWebhook($this->pam, talkMessage('Voici la terrasse', type: 'Activity', name: 'file_shared', parameters: [
            'actor' => $actor, 'file' => talkFile('42', 'terrasse.jpg', 'image/jpeg'),
        ]))->assertOk();
        postToTalkWebhook($this->pam, talkMessage('{file}', type: 'Activity', name: 'file_shared', id: '1568', parameters: [
            'actor' => $actor, 'file' => talkFile('43', 'Voice 001.mp3', 'audio/mpeg', 'no'),
        ]))->assertOk();

        Queue::assertPushed(TalkTurn::class, fn (TalkTurn $job): bool => $job->message === 'Voici la terrasse'
            && $job->files === [['id' => '42', 'name' => 'terrasse.jpg', 'mimetype' => 'image/jpeg', 'preview' => true]]);
        Queue::assertPushed(TalkTurn::class, fn (TalkTurn $job): bool => $job->message === '' && $job->files[0]['mimetype'] === 'audio/mpeg');
    });

    test('a photo as Talk 23 really sends it (Activity named message, the caption and a file parameter) queues a turn', function () {
        postToTalkWebhook($this->pam, talkMessage('Voici la terrasse', type: 'Activity', name: 'message', parameters: [
            'actor' => ['type' => 'user', 'id' => 'oli', 'name' => 'Olivier'],
            'file' => talkFile('42', 'terrasse.jpg', 'image/jpeg'),
        ]))->assertOk();

        Queue::assertPushed(TalkTurn::class, fn (TalkTurn $job): bool => $job->message === 'Voici la terrasse'
            && $job->files === [['id' => '42', 'name' => 'terrasse.jpg', 'mimetype' => 'image/jpeg', 'preview' => true]]);
    });

    test('a message of the person that cannot be read is never dropped in silence', function () {
        $payload = talkMessage('', name: '');
        $payload['object']['content'] = 'not json';

        postToTalkWebhook($this->pam, $payload)->assertOk();

        Queue::assertPushed(TalkTurn::class, fn (TalkTurn $job): bool => $job->message === '' && $job->files === []);
    });

    test('an assistant without a Talk bot has no webhook', function () {
        $other = Assistant::factory()->create();

        postToTalkWebhook($other, talkMessage('Bonjour'))->assertNotFound();
    });
});

describe('a turn', function () {
    beforeEach(function () {
        config(['ai.conversations.generate_title' => false]);
        Storage::fake('local');
        PersonalAssistant::fake(fn (string $prompt): string => "Réponse à : {$prompt}");
        Http::preventStrayRequests();
        Http::fake(['cloud.test/ocs/v2.php/apps/spreed/api/v1/bot/*' => Http::response(['ocs' => ['data' => []]], 201)]);
    });

    test('answers in the same Talk conversation through the bot API, signed with the shared secret', function () {
        (new TalkTurn($this->pam->id, 'room1', 'Quelles arrivées demain ?', 1567))->handle();

        Http::assertSent(function (HttpRequest $request): bool {
            $random = $request->header('X-Nextcloud-Talk-Bot-Random')[0] ?? '';

            return $request->url() === 'https://cloud.test/ocs/v2.php/apps/spreed/api/v1/bot/room1/message'
                && $request->header('OCS-APIRequest')[0] === 'true'
                && $request['message'] === 'Réponse à : [talk] Quelles arrivées demain ?'
                && hash_equals(hash_hmac('sha256', $random.$request['message'], TALK_SECRET), $request->header('X-Nextcloud-Talk-Bot-Signature')[0] ?? '');
        });
    });

    test('answers without quoting the message when nothing was written after it', function () {
        Queue::fake();
        postToTalkWebhook($this->pam, talkMessage('Quelles arrivées demain ?', id: '1567'));

        (new TalkTurn($this->pam->id, 'room1', 'Quelles arrivées demain ?', 1567))->handle();

        Http::assertSent(fn (HttpRequest $request): bool => str_ends_with($request->url(), '/bot/room1/message') && ! isset($request['replyTo']));
    });

    test('quotes the message it answers when another one was written in the conversation in the meantime', function () {
        Queue::fake();
        postToTalkWebhook($this->pam, talkMessage('Quelles arrivées demain ?', id: '1567'));
        postToTalkWebhook($this->pam, talkMessage('Et après-demain ?', id: '1568'));

        (new TalkTurn($this->pam->id, 'room1', 'Quelles arrivées demain ?', 1567))->handle();

        Http::assertSent(fn (HttpRequest $request): bool => str_ends_with($request->url(), '/bot/room1/message')
            && str_contains($request['message'], 'Quelles arrivées demain ?') && $request['replyTo'] === 1567);
    });

    test('a message written in another conversation does not count', function () {
        Queue::fake();
        postToTalkWebhook($this->pam, talkMessage('Quelles arrivées demain ?', id: '1567'));
        postToTalkWebhook($this->pam, talkMessage('Ailleurs', token: 'room2', id: '1600'));

        (new TalkTurn($this->pam->id, 'room1', 'Quelles arrivées demain ?', 1567))->handle();

        Http::assertSent(fn (HttpRequest $request): bool => str_ends_with($request->url(), '/bot/room1/message') && ! isset($request['replyTo']));
    });

    test('runs as the mapped PamCP user, told to answer short for a phone', function () {
        (new TalkTurn($this->pam->id, 'room1', 'Bonjour', 1))->handle();

        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains((string) $prompt->agent->instructions(), 'Nextcloud Talk')
            && str_contains((string) $prompt->agent->instructions(), "You're talking with Oli."));
    });

    test('Talk continues the main thread the web chat continues, tagged [talk], from any of its rooms', function () {
        config(['queue.default' => 'sync']);
        $this->actingAs($this->owner);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->pam);

        Livewire::test(Chat::class)->fillForm(['message' => 'Salut Pam'])->call('send');
        $web = DB::table('agent_conversation_messages')->where('content', 'Salut Pam')->value('conversation_id');

        (new TalkTurn($this->pam->id, 'room1', 'Depuis le téléphone', 2))->handle();
        (new TalkTurn($this->pam->id, 'room2', 'Une autre conversation Talk', 3))->handle();

        expect(DB::table('agent_conversation_messages')->where('role', 'user')->orderBy('id')->pluck('conversation_id')->unique()->all())->toBe([$web])
            ->and(collect(Livewire::test(Chat::class)->get('transcript'))->pluck('content')->all())
            ->toContain('Salut Pam', '[talk] Depuis le téléphone', '[talk] Une autre conversation Talk');

        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === '[talk] Depuis le téléphone'
            && str_contains((string) $prompt->agent->instructions(), 'your main thread'));
    });

    test('after a new topic is started on the web, Talk stays on the main thread', function () {
        config(['queue.default' => 'sync']);
        $this->actingAs($this->owner);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->pam);

        $chat = Livewire::test(Chat::class)->fillForm(['message' => 'Ancienne conversation'])->call('send')->call('onStreamEnd', ['reason' => 'stop']);
        $chat->call('startNewConversation')->fillForm(['message' => 'Nouvelle conversation'])->call('send');
        $main = DB::table('agent_conversation_messages')->where('content', 'Ancienne conversation')->value('conversation_id');

        (new TalkTurn($this->pam->id, 'room1', 'Suite au téléphone', 2))->handle();

        expect(DB::table('agent_conversation_messages')->where('content', '[talk] Suite au téléphone')->value('conversation_id'))->toBe($main)
            ->and(DB::table('agent_conversation_messages')->where('content', 'Nouvelle conversation')->value('conversation_id'))->not->toBe($main)
            ->and(AssistantTalkConversation::where('token', 'room1')->sole()->conversation_id)->toBe($main);
    });

    test('with no conversation yet, Talk starts the one the web chat will then continue', function () {
        (new TalkTurn($this->pam->id, 'room1', 'Premier message', 1))->handle();

        $this->actingAs($this->owner);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->pam);

        expect(collect(Livewire::test(Chat::class)->get('transcript'))->pluck('content')->all())->toContain('[talk] Premier message');
    });

    test('a long main thread is summarised on Talk too, its last messages kept verbatim', function () {
        config(['assistant-mcp-engine.in_world.compact_at' => 300, 'assistant-mcp-engine.in_world.keep' => 100]);
        ConversationSummary::fake(fn (): string => 'They planned the week.');

        foreach (range(1, 4) as $turn) {
            (new TalkTurn($this->pam->id, 'room1', "Message {$turn}: ".str_repeat('words ', 10), $turn))->handle();
        }

        expect(AssistantChat::between($this->owner, $this->pam)->summary)->toBe('They planned the week.');
        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, 'Message 4')
            && str_contains((string) $prompt->agent->instructions(), 'They planned the week.'));
    });

    test('photos are read through Nextcloud previews, as the assistant\'s Nextcloud account, and reach the model as images', function () {
        $this->pam->update(['nextcloud_login' => 'pam.molly', 'nextcloud_password' => 'app-password']);
        Http::fake(['cloud.test/index.php/core/preview*' => Http::response('jpeg-bytes', 200, ['Content-Type' => 'image/jpeg'])]);

        (new TalkTurn($this->pam->id, 'room1', 'Voici la terrasse', 9, [
            ['id' => '42', 'name' => 'terrasse.jpg', 'mimetype' => 'image/jpeg', 'preview' => true],
            ['id' => '44', 'name' => 'piscine.heic', 'mimetype' => 'image/heic', 'preview' => true],
        ]))->handle();

        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === '[talk] Voici la terrasse' && count($prompt->attachments) === 2);
        Http::assertSent(fn (HttpRequest $request): bool => str_starts_with($request->url(), 'https://cloud.test/index.php/core/preview?')
            && str_contains($request->url(), 'fileId=42') && str_contains($request->url(), 'x=1600')
            && $request->header('Authorization')[0] === 'Basic '.base64_encode('pam.molly:app-password'));
    });

    test('something that could not be read gets one short line saying so, and no turn', function () {
        (new TalkTurn($this->pam->id, 'room1', '', 9))->handle();

        PersonalAssistant::assertNeverPrompted();
        Http::assertSent(fn (HttpRequest $request): bool => $request['message'] === __('talk.unreadable', locale: 'fr'));
    });

    test('a photo is kept as a stored reference, never as bytes in the conversation, and comes back with the history', function () {
        $this->pam->update(['nextcloud_login' => 'pam.molly', 'nextcloud_password' => 'app-password']);
        Http::fake(['cloud.test/index.php/core/preview*' => Http::response(random_bytes(300_000), 200, ['Content-Type' => 'image/jpeg'])]);

        (new TalkTurn($this->pam->id, 'room1', 'Voici la terrasse', 9, [['id' => '42', 'name' => 'terrasse.jpg', 'mimetype' => 'image/jpeg', 'preview' => true]]))->handle();
        (new TalkTurn($this->pam->id, 'room1', 'Et la piscine ?', 10))->handle();

        $stored = DB::table('agent_conversation_messages')->where('content', '[talk] Voici la terrasse')->value('attachments');
        $conversation = DB::table('agent_conversation_messages')->where('content', '[talk] Voici la terrasse')->value('conversation_id');

        expect(strlen($stored))->toBeLessThan(500)
            ->and(json_decode($stored, true)[0])->toMatchArray(['type' => 'stored-image', 'disk' => 'local'])
            ->and(Storage::disk('local')->exists(json_decode($stored, true)[0]['path']))->toBeTrue();
        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === '[talk] Et la piscine ?');
        expect(collect(app(ConversationStore::class)->getLatestConversationMessages($conversation, 10))
            ->contains(fn ($message): bool => collect($message->attachments ?? [])->contains(fn ($file): bool => $file instanceof StoredImage)))->toBeTrue();
    });

    test('a voice message gets one short line, and no turn', function () {
        (new TalkTurn($this->pam->id, 'room1', '', 9, [['id' => '43', 'name' => 'Voice 001.mp3', 'mimetype' => 'audio/mpeg', 'preview' => false]]))->handle();

        PersonalAssistant::assertNeverPrompted();
        Http::assertSent(fn (HttpRequest $request): bool => $request['message'] === __('talk.voice', locale: 'fr'));
    });

    test('other files are named and the person told only photos are read; nothing else, no turn', function () {
        (new TalkTurn($this->pam->id, 'room1', '', 9, [['id' => '45', 'name' => 'contrat.pdf', 'mimetype' => 'application/pdf', 'preview' => true]]))->handle();

        PersonalAssistant::assertNeverPrompted();
        Http::assertSent(fn (HttpRequest $request): bool => str_contains($request['message'], 'contrat.pdf') && str_contains($request['message'], 'photos'));
    });

    test('at most five photos per message are read; the others are named as not read', function () {
        $this->pam->update(['nextcloud_login' => 'pam.molly', 'nextcloud_password' => 'app-password']);
        Http::fake(['cloud.test/index.php/core/preview*' => Http::response('jpeg-bytes', 200, ['Content-Type' => 'image/jpeg'])]);
        $photos = array_map(fn (int $i): array => ['id' => (string) $i, 'name' => "photo{$i}.jpg", 'mimetype' => 'image/jpeg', 'preview' => true], range(1, 7));

        (new TalkTurn($this->pam->id, 'room1', 'Les photos', 9, $photos))->handle();

        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => count($prompt->attachments) === 5);
        Http::assertSent(fn (HttpRequest $request): bool => str_contains($request['message'] ?? '', 'photo6.jpg') && str_contains($request['message'] ?? '', 'photo7.jpg'));
    });

    test('each model call may take the Talk time, longer than laravel/ai\'s 60 seconds, still within the job\'s own limit', function () {
        (new TalkTurn($this->pam->id, 'room1', 'Écris un article', 1))->handle();
        config(['assistant-mcp-engine.talk.model_timeout' => 45]);
        (new TalkTurn($this->pam->id, 'room1', 'Encore un', 2))->handle();

        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, 'Écris un article') && $prompt->timeout === 180);
        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, 'Encore un') && $prompt->timeout === 45);
        expect(config('assistant-mcp-engine.talk.model_timeout'))->toBeLessThan((new TalkTurn($this->pam->id, 'room1', '', 3))->timeout);
    });

    test('a record of tools the model copied into its reply is never posted', function () {
        PersonalAssistant::fake(["Voilà l'article.\n\n⟦tools used: get_skill(skill_id: 10); get_memory(memory_id: 51)⟧"]);

        (new TalkTurn($this->pam->id, 'room1', 'Écris un article', 1))->handle();

        Http::assertSent(fn (HttpRequest $request): bool => ($request['message'] ?? null) === "Voilà l'article.");
    });

    test('a turn that fails before its first step keeps the person\'s message in the thread, once', function () {
        (new TalkTurn($this->pam->id, 'room1', 'Écris un article', 1))->handle();
        PersonalAssistant::fake(fn () => throw new RuntimeException('provider down'));

        expect(fn () => (new TalkTurn($this->pam->id, 'room1', 'Tu en es où ?', 2))->handle())->toThrow(RuntimeException::class);

        $users = DB::table('agent_conversation_messages')->where('role', 'user')->orderBy('id')->get(['conversation_id', 'content']);

        expect($users->pluck('content')->all())->toBe(['[talk] Écris un article', '[talk] Tu en es où ?'])
            ->and($users->pluck('conversation_id')->unique())->toHaveCount(1);
    });

    test('a web turn that fails before its first step keeps the person\'s message in the thread too', function () {
        config(['queue.default' => 'sync']);
        $this->actingAs($this->owner);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->pam);

        Livewire::test(Chat::class)->fillForm(['message' => 'Salut Pam'])->call('send');
        PersonalAssistant::fake(fn () => throw new RuntimeException('provider down'));
        rescue(fn () => Livewire::test(Chat::class)->fillForm(['message' => 'Tu es là ?'])->call('send'), report: false);

        expect(DB::table('agent_conversation_messages')->where('role', 'user')->orderBy('id')->pluck('content')->all())->toBe(['Salut Pam', 'Tu es là ?']);
    });

    test('during a Talk turn its conversation is known, so a file can be attached there; never after', function () {
        PersonalAssistant::fake(function () use (&$room) {
            $room = app()->bound(TalkRoom::class) ? app(TalkRoom::class)->token : null;

            return 'Voilà.';
        });

        (new TalkTurn($this->pam->id, 'room1', 'Montre-moi la photo', 1))->handle();

        expect($room)->toBe('room1')->and(app()->bound(TalkRoom::class))->toBeFalse();
    });

    test('the model is told earlier tool results are not repeated, so it reads again only what it needs', function () {
        (new TalkTurn($this->pam->id, 'room1', 'Bonjour', 1))->handle();

        PersonalAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains((string) $prompt->agent->instructions(), 'results are not repeated')
            && str_contains((string) $prompt->agent->instructions(), 'only what this reply needs'));
    });

    test('a turn that fails tells the person in Talk instead of staying silent', function () {
        PersonalAssistant::fake(fn () => throw new RuntimeException('provider down'));

        $job = new TalkTurn($this->pam->id, 'room1', 'Bonjour', 1);

        try {
            $job->handle();
        } catch (Throwable $e) {
            $job->failed($e);
        }

        Http::assertSent(fn (HttpRequest $request): bool => str_contains($request['message'] ?? '', 'pas pu répondre'));
    });
});

describe('a turn on the model', function () {
    test('only the text of the last step goes back to Talk, never what was said before a tool call', function () {
        config(['ai.conversations.generate_title' => false]);
        twoStepAnthropic($this->pam, 'create_memory');
        Http::fake(['cloud.test/ocs/v2.php/apps/spreed/api/v1/bot/*' => Http::response(['ocs' => ['data' => []]], 201)]);

        (new TalkTurn($this->pam->id, 'room1', 'Et les images ?', 5))->handle();

        Http::assertSent(fn (HttpRequest $request): bool => str_ends_with($request->url(), '/bot/room1/message') && $request['message'] === 'Voici les images.');
    });
});

describe('an answer that comes back empty', function () {
    beforeEach(function () {
        config(['ai.conversations.generate_title' => false]);
        Http::fake(['cloud.test/ocs/v2.php/apps/spreed/api/v1/bot/*' => Http::response(['ocs' => ['data' => []]], 201)]);
    });

    test('cut before its first word, it is asked again once and the second answer is posted', function () {
        stepsAnthropic($this->pam, [['', null, [], 'max_tokens'], ['Voici le brouillon.']]);

        (new TalkTurn($this->pam->id, 'room1', 'Un brouillon ?', 1))->handle();

        Http::assertSent(fn (HttpRequest $request): bool => ($request['message'] ?? null) === 'Voici le brouillon.');
    });

    test('cut twice, the person reads that the answer was cut', function () {
        stepsAnthropic($this->pam, [['', null, [], 'max_tokens'], ['', null, [], 'max_tokens']]);

        (new TalkTurn($this->pam->id, 'room1', 'Un brouillon ?', 1))->handle();

        Http::assertSent(fn (HttpRequest $request): bool => ($request['message'] ?? null) === __('talk.answer_cut', locale: 'fr'));
    });
});

describe('assistant:talk command', function () {
    test('sets the bot secret from the environment, the allowed Nextcloud user and the PamCP user, never showing the secret', function () {
        $assistant = Assistant::factory()->create(['slug' => 'designer']);
        putenv('TALK_BOT_SECRET='.TALK_SECRET);

        $this->artisan('assistant:talk', ['assistant' => 'designer', 'nextcloud-user' => 'oli@example.test', 'user' => $this->owner->email])
            ->doesntExpectOutputToContain(TALK_SECRET)
            ->assertSuccessful();
        putenv('TALK_BOT_SECRET');

        expect($assistant->fresh()->talk_secret)->toBe(TALK_SECRET)
            ->and($assistant->fresh()->options['talk'])->toBe(['actor' => 'users/oli@example.test', 'user_id' => $this->owner->id]);
    });

    test('refuses a secret shorter than Talk accepts', function () {
        Assistant::factory()->create(['slug' => 'designer']);
        putenv('TALK_BOT_SECRET=short');

        $this->artisan('assistant:talk', ['assistant' => 'designer', 'nextcloud-user' => 'oli', 'user' => $this->owner->email])->assertFailed();
        putenv('TALK_BOT_SECRET');
    });
});

describe('a turn whose last step is only a tool record', function () {
    beforeEach(fn () => config(['ai.conversations.generate_title' => false]));

    test('delivers the answer of the step before, and the thread keeps it', function () {
        AssistantMcpServer::create(['assistant_id' => $this->pam->id, 'name' => 'snap', 'url' => 'http://snap.test/mcp']);
        fakeConnector('http://snap.test/mcp');
        stepsAnthropic($this->pam, [
            ['Je regarde.', 'snap_get_status'],
            ['Voici mon plan en trois articles. Je rédige les trois ?', 'snap_get_status'],
            ['⟦tools used: snap_get_status()⟧'],
        ]);
        Http::fake(['cloud.test/ocs/v2.php/apps/spreed/api/v1/bot/*' => Http::response(['ocs' => ['data' => []]], 201)]);

        (new TalkTurn($this->pam->id, 'room1', 'Un plan ?', 1))->handle();

        Http::assertSent(fn (HttpRequest $request): bool => ($request['message'] ?? null) === 'Voici mon plan en trois articles. Je rédige les trois ?');
        expect(DB::table('agent_conversation_messages')->where('role', 'assistant')->value('content'))->toBe('Voici mon plan en trois articles. Je rédige les trois ?');
    });
});
