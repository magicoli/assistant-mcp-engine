<?php

namespace Magicoli\AssistantMcpEngine\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantMailAccount;

/**
 * @extends Factory<AssistantMailAccount>
 */
class AssistantMailAccountFactory extends Factory
{
    protected $model = AssistantMailAccount::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $domain = fake()->domainName();
        $userModel = config('auth.providers.users.model');

        return [
            'user_id' => $userModel::factory(),
            'label' => fake()->company(),
            'type' => fake()->randomElement(['default', 'work', 'personal', 'shared', 'other']),
            'context' => fake()->sentence(),
            'from_name' => fake()->name(),
            'from_address' => fake()->safeEmail(),
            'imap_host' => "imap.{$domain}",
            'imap_port' => 993,
            'imap_encryption' => 'ssl',
            'imap_username' => fake()->userName(),
            'imap_password' => fake()->password(),
            'smtp_host' => "smtp.{$domain}",
            'smtp_port' => 587,
            'smtp_encryption' => 'tls',
            'smtp_username' => fake()->userName(),
            'smtp_password' => fake()->password(),
            'signature' => null,
            'templates_folder' => null,
            'drafts_folder' => null,
            'sent_folder' => null,
            'always_bcc' => null,
        ];
    }

    /** Shares the account with these assistants. */
    public function sharedWith(Assistant ...$assistants): static
    {
        return $this->afterCreating(fn (AssistantMailAccount $account) => $account->assistants()->syncWithoutDetaching(array_map(fn (Assistant $assistant): int => $assistant->getKey(), $assistants)));
    }
}
