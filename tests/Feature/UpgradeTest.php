<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Magicoli\AssistantMcpEngine\Ai\Agents\PersonalAssistant;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantChat;
use Magicoli\AssistantMcpEngine\Models\AssistantMailAccount;
use Magicoli\AssistantMcpEngine\Models\AssistantMemory;
use Magicoli\AssistantMcpEngine\Models\AssistantSkill;
use Magicoli\AssistantMcpEngine\Models\AssistantTalkConversation;
use Magicoli\AssistantMcpEngine\Tests\Fixtures\User;

/** Runs the migrations that give every assistant its own memories, skills (through roles) and mail accounts, in order or backwards. */
function upgrade(string $direction = 'up'): void
{
    $files = [
        ...glob(__DIR__.'/../../database/migrations/2026_12_15_100*.php'),
        ...glob(__DIR__.'/../../database/migrations/2026_12_18_*.php'),
        __DIR__.'/../../database/migrations/2026_12_25_120000_create_assistant_roles.php',
    ];

    foreach ($direction === 'up' ? $files : array_reverse($files) as $file) {
        (require $file)->{$direction}();
    }
}

describe('upgrading an earlier version', function () {
    beforeEach(function () {
        upgrade('down');

        $this->user = User::factory()->create();
        [$this->first, $this->second] = Assistant::factory()->count(2)->create(['owner_id' => $this->user->id]);

        $this->insert = fn (string $table, array $values): int => DB::table($table)->insertGetId([
            'owner_user_id' => $this->user->id, 'name' => 'Card', 'slug' => Str::random(), 'description' => 'd',
            'content' => encrypt('- one line', false), 'is_active' => true, 'created_at' => now(), 'updated_at' => now(), ...$values,
        ]);
    });

    test('a memory of all the assistants becomes one memory of each', function () {
        $shared = ($this->insert)('assistant_memories', ['category' => 'topics', 'slug' => 'shared']);
        $own = ($this->insert)('assistant_memories', ['category' => 'topics', 'slug' => 'own', 'assistant_id' => $this->second->id]);

        upgrade();

        expect(AssistantMemory::find($shared)->assistant_id)->toBe($this->first->id)
            ->and(AssistantMemory::forContext($this->user, $this->first)->pluck('slug')->all())->toBe(['shared'])
            ->and(AssistantMemory::forContext($this->user, $this->second)->pluck('slug')->sort()->values()->all())->toBe(['own', 'shared'])
            ->and(AssistantMemory::forContext($this->user, $this->second)->pluck('content')->unique()->all())->toBe(['- one line'])
            ->and(AssistantMemory::find($own)->assistant_id)->toBe($this->second->id);
    });

    test('a skill keeps the one assistant it was limited to, or all of its owner\'s', function () {
        $limited = ($this->insert)('assistant_skills', ['slug' => 'limited', 'assistant_id' => $this->second->id]);
        ($this->insert)('assistant_skills', ['slug' => 'open']);

        upgrade();

        expect(AssistantSkill::find($limited)->assistants()->modelKeys())->toBe([$this->second->id])
            ->and(AssistantSkill::forContext($this->user, $this->first)->pluck('slug')->all())->toBe(['open'])
            ->and(AssistantSkill::forContext($this->user, $this->second)->pluck('slug')->sort()->values()->all())->toBe(['limited', 'open']);
    });

    test('a skill goes on the list of every assistant its owner reaches, no other', function () {
        $foreign = Assistant::factory()->create();
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $skill = ($this->insert)('assistant_skills', ['slug' => 'open']);
        $adminSkill = ($this->insert)('assistant_skills', ['slug' => 'admin', 'owner_user_id' => $admin->id]);

        upgrade();

        expect(AssistantSkill::find($skill)->assistants()->modelKeys())->toEqualCanonicalizing([$this->first->id, $this->second->id])
            ->and(AssistantSkill::find($adminSkill)->assistants()->modelKeys())->toEqualCanonicalizing([$this->first->id, $this->second->id, $foreign->id]);
    });

    test('an app that already listed its skills keeps the ones switched off', function () {
        $off = ($this->insert)('assistant_skills', ['slug' => 'off']);
        DB::table('migrations')->where('migration', 'like', '2026_12_15_100%')->orWhere('migration', 'like', '2026_12_25_120000%')->delete();
        expect(DB::table('migrations')->where('migration', '2026_12_18_120000_list_skills_on_assistants')->exists())->toBeTrue();

        $this->artisan('migrate')->assertSuccessful();

        expect(AssistantSkill::find($off)->assistants()->count())->toBe(0);
    });

    test('an app that ran these migrations before the engine keeps its Nextcloud, Talk, token and bcc settings', function () {
        $this->first->update(['nextcloud_login' => 'first', 'nextcloud_password' => 'app-password', 'talk_secret' => 'bot-secret']);
        DB::table('talk_conversations')->insert(['assistant_id' => $this->first->id, 'token' => 'room', 'conversation_id' => 'conversation']);
        $token = $this->user->createToken('client')->accessToken;
        $token->forceFill(['assistant_id' => $this->second->id])->save();
        $account = AssistantMailAccount::factory()->create(['user_id' => $this->user->id, 'always_bcc' => 'archive@example.org']);

        $rename = '2026_08_23_120002_rename_mail_accounts_to_assistant_mail_accounts_table';
        (require __DIR__."/../../database/migrations/{$rename}.php")->down();
        DB::table('migrations')->where('migration', $rename)
            ->orWhere('migration', 'like', '2026_12_15_100%')
            ->orWhere('migration', 'like', '2026_12_18_%')
            ->orWhere('migration', 'like', '2026_12_25_120000%')
            ->delete();
        expect(Schema::hasTable('assistant_mail_accounts'))->toBeFalse();

        $this->artisan('migrate')->assertSuccessful();

        expect($this->first->fresh())->nextcloud_login->toBe('first')->nextcloud_password->toBe('app-password')->talk_secret->toBe('bot-secret')
            ->and(AssistantTalkConversation::sole())->assistant_id->toBe($this->first->id)->conversation_id->toBe('conversation')
            ->and($token->fresh()->assistant_id)->toBe($this->second->id)
            ->and($account->fresh()->alwaysBcc())->toBe(['archive@example.org']);
    });

    test('a mail account starts shared with every assistant its owner has', function () {
        $stranger = Assistant::factory()->create();
        $account = AssistantMailAccount::factory()->create(['user_id' => $this->user->id]);

        upgrade();

        expect($account->assistants()->pluck('assistants.id')->sort()->values()->all())->toBe([$this->first->id, $this->second->id])
            ->and(AssistantMailAccount::forContext($this->user, $stranger)->exists())->toBeFalse();
    });

    test('an app that had these tables before the engine keeps what they hold', function () {
        $memory = ($this->insert)('assistant_memories', ['category' => 'topics', 'assistant_id' => $this->first->id]);
        $skill = ($this->insert)('assistant_skills', ['slug' => 'limited']);
        Schema::table('assistant_skills', fn (Blueprint $table) => $table->dropConstrainedForeignId('assistant_id'));

        Schema::create('memory_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('memory_id')->constrained('assistant_memories')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable();
            $table->string('category');
            $table->string('name');
            $table->text('description');
            $table->longText('content');
            $table->boolean('is_active');
            $table->timestamps();
        });
        Schema::create('assistant_skill', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assistant_id')->constrained('assistants')->cascadeOnDelete();
            $table->foreignId('skill_id')->constrained('assistant_skills')->cascadeOnDelete();
            $table->timestamps();
        });
        Schema::create('assistant_mail_account', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assistant_id')->constrained('assistants')->cascadeOnDelete();
            $table->foreignId('mail_account_id')->constrained('assistant_mail_accounts')->cascadeOnDelete();
            $table->timestamps();
        });
        Schema::create('assistant_chats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->foreignId('assistant_id');
            $table->timestamps();
        });

        DB::table('memory_revisions')->insert(['id' => 7, 'memory_id' => $memory, 'category' => 'topics', 'name' => 'Before', 'description' => 'd', 'content' => encrypt('- older line', false), 'is_active' => true]);
        $account = AssistantMailAccount::factory()->create(['user_id' => $this->user->id]);
        DB::table('assistant_mail_account')->insert(['assistant_id' => $this->second->id, 'mail_account_id' => $account->id]);
        DB::table('assistant_skill')->insert([['assistant_id' => $this->first->id, 'skill_id' => $skill], ['assistant_id' => $this->second->id, 'skill_id' => $skill]]);
        $chat = DB::table('assistant_chats')->insertGetId(['user_id' => $this->user->id, 'assistant_id' => $this->first->id]);
        $participant = ['participant_type' => 'App\Models\AssistantChat', 'participant_id' => $chat];
        DB::table('agent_conversations')->insert(['id' => 'conversation', ...$participant, 'title' => 't', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('agent_conversation_messages')->insert(['id' => 'message', 'conversation_id' => 'conversation', ...$participant, 'agent' => 'App\Ai\Agents\PersonalAssistant', 'role' => 'user', 'content' => 'Hello', 'attachments' => '[]', 'steps' => '[]', 'usage' => '[]', 'meta' => '[]', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('media')->insert(['model_type' => 'App\Models\Assistant', 'model_id' => $this->first->id, 'collection_name' => 'avatar', 'name' => 'a', 'file_name' => 'a.png', 'disk' => 'public', 'size' => 1, 'manipulations' => '[]', 'custom_properties' => '[]', 'generated_conversions' => '[]', 'responsive_images' => '[]']);

        upgrade();

        expect(AssistantMemory::find($memory)->revisions->pluck('content', 'id')->all())->toBe([7 => '- older line'])
            ->and(AssistantSkill::find($skill)->assistants()->modelKeys())->toEqualCanonicalizing([$this->first->id, $this->second->id])
            ->and((new PersonalAssistant($this->user, $this->first))->continueLastConversation(AssistantChat::between($this->user, $this->first))->currentConversation())->toBe('conversation')
            ->and($this->first->media()->count())->toBe(1)
            ->and($account->assistants()->modelKeys())->toBe([$this->second->id])
            ->and(Schema::hasTable('memory_revisions') || Schema::hasTable('assistant_skill') || Schema::hasTable('assistant_mail_account'))->toBeFalse();
    });
});
