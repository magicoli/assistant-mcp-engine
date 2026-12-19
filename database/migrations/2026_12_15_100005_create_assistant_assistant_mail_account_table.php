<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A mail account is reachable only by the assistants it is shared with. The shares come from
 * the `assistant_mail_account` pivot of an app that already had one; otherwise every account
 * starts shared with every assistant its owner belongs to or owns.
 */
return new class extends Migration
{
    public function up(): void
    {
        $shares = Schema::hasTable('assistant_mail_account')
            ? DB::table('assistant_mail_account')->orderBy('id')->get(['assistant_id', 'mail_account_id'])
            : $this->everyAssistantOfTheOwner();

        Schema::create('assistant_assistant_mail_account', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assistant_id')->constrained('assistants')->cascadeOnDelete();
            // Named: the default name is over the 64 characters of MariaDB
            $table->foreignId('assistant_mail_account_id')->constrained('assistant_mail_accounts', indexName: 'assistant_assistant_mail_account_account_foreign')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['assistant_id', 'assistant_mail_account_id'], 'assistant_assistant_mail_account_unique');
        });

        DB::table('assistant_assistant_mail_account')->insert($shares->map(fn (object $share): array => [
            'assistant_id' => $share->assistant_id,
            'assistant_mail_account_id' => $share->mail_account_id,
            'created_at' => now(),
            'updated_at' => now(),
        ])->all());

        Schema::dropIfExists('assistant_mail_account');
    }

    /** @return Collection<int, object{assistant_id: int, mail_account_id: int}> */
    private function everyAssistantOfTheOwner(): Collection
    {
        $columns = config('permission.column_names');
        $morphClass = (new (config('auth.providers.users.model')))->getMorphClass();

        return DB::table('assistant_mail_accounts')->orderBy('id')->get(['id', 'user_id'])->flatMap(function (object $account) use ($columns, $morphClass): array {
            $member = DB::table(config('permission.table_names.model_has_roles'))
                ->where('model_type', $morphClass)
                ->where($columns['model_morph_key'] ?? 'model_id', $account->user_id)
                ->select($columns['team_foreign_key'] ?? 'team_id');

            return DB::table('assistants')->where('owner_id', $account->user_id)->orWhereIn('id', $member)->orderBy('id')->pluck('id')
                ->map(fn (int $assistantId): object => (object) ['assistant_id' => $assistantId, 'mail_account_id' => $account->id])
                ->all();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_assistant_mail_account');
    }
};
