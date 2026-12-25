<?php

namespace Magicoli\AssistantMcpEngine\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;
use Magicoli\AssistantMcpEngine\Models\AssistantRole;
use Magicoli\AssistantMcpEngine\Models\AssistantSkill;
use Magicoli\AssistantMcpEngine\Models\McpTool;
use RuntimeException;

/**
 * Applies a file of roles and assistants, so the same setup can be written again and checked: each run
 * gives the same result. The file returns:
 *
 *     [
 *         'owner' => 'owner@example.org',           // email or id of the user who owns the roles and new assistants
 *         'tools' => ['route_plan' => ['family' => 'movement', 'description' => '…']],   // tools of the OpenSim connector
 *         'skills' => ['deck' => ['name' => 'Task board', 'description' => '…', 'content' => '…']],
 *         'roles' => ['builder' => ['name' => 'Builder', 'description' => '…', 'skills' => [skill slugs],
 *                     'families' => [tool families], 'tools' => [more tool names]]],
 *         'assistants' => ['julia' => ['name' => 'Julia Turing', 'roles' => [role slugs], 'about' => 'You are…',
 *                     'avatar' => ['first_name' => …, 'last_name' => …, 'login_uri' => …, 'connector_url' => …]]],
 *         'remove_roles' => [role slugs],
 *     ]
 *
 * A tool is created or given its family and description (roles then take it through their families). A skill
 * of the owner is created or updated with what is given. A role gets exactly the skills and tools listed; an assistant exactly the roles listed, kept roles of
 * other owners aside. A missing assistant is created with nothing else on (no keys, mail, Talk, files);
 * a given name renames an existing one, a given about replaces its own text (options.ai.notes). A missing avatar is added, enabled, with no password: its
 * connector gets its login elsewhere. Every change is printed, and logged once written.
 */
class RolesCommand extends Command
{
    protected $signature = 'assistant:roles {file : PHP file returning the roles and assistants} {--dry-run : Print what would change, change nothing}';

    protected $description = 'Apply a file of roles and assistants (repeatable)';

    /** @var list<string> */
    private array $changes = [];

    public function handle(): int
    {
        $file = $this->argument('file');
        if (! is_file($file)) {
            $this->error("No such file: {$file}");

            return self::FAILURE;
        }

        $plan = require $file;
        $userModel = config('auth.providers.users.model');
        $owner = is_numeric($plan['owner'] ?? null) ? $userModel::find($plan['owner']) : $userModel::where('email', $plan['owner'] ?? '')->first();
        if (! $owner) {
            $this->error('No such owner.');

            return self::FAILURE;
        }

        try {
            DB::transaction(function () use ($plan, $owner): void {
                foreach ($plan['tools'] ?? [] as $name => $tool) {
                    $this->tool($name, $tool);
                }
                foreach ($plan['skills'] ?? [] as $slug => $skill) {
                    $this->skill($owner, $slug, $skill);
                }
                $roles = collect($plan['roles'] ?? [])->map(fn (array $role, string $slug): AssistantRole => $this->role($owner, $slug, $role));
                foreach ($plan['assistants'] ?? [] as $slug => $assistant) {
                    $this->assistant($owner, $slug, $assistant, $roles->all());
                }
                foreach ($plan['remove_roles'] ?? [] as $slug) {
                    $this->removeRole($owner, $slug);
                }

                if ($this->option('dry-run')) {
                    throw new RuntimeException('dry run');
                }
            });
            foreach ($this->changes as $change) {
                Log::info("assistant:roles {$change}");
            }
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() !== 'dry run') {
                $this->error($exception->getMessage());

                return self::FAILURE;
            }
            $this->warn('Dry run: nothing was changed.');
        }

        return self::SUCCESS;
    }

    /** @param  array{family?: ?string, description?: ?string, always?: bool}  $data */
    private function tool(string $name, array $data): void
    {
        $tool = McpTool::firstOrNew(['server' => McpTool::OPENSIM, 'name' => $name]);
        $created = ! $tool->exists;
        $tool->fill(array_intersect_key($data, array_flip(['family', 'description', 'always'])));
        if ($created || $tool->isDirty()) {
            $tool->save();
            $this->say(($created ? 'created' : 'updated')." tool {$name}".($tool->family ? " ({$tool->family})" : ''));
        }
    }

    /** @param  array{name: string, description: string, content: string}  $data */
    private function skill(mixed $owner, string $slug, array $data): void
    {
        $skill = AssistantSkill::firstOrNew(['owner_user_id' => $owner->getKey(), 'owner_assistant_id' => null, 'slug' => $slug]);
        $created = ! $skill->exists;
        $skill->fill(['name' => $data['name'], 'description' => $data['description'], 'content' => $data['content']]);
        if ($created) {
            $skill->is_active = true;
        }
        if ($created || $skill->isDirty()) {
            $skill->save();
            $this->say(($created ? 'created' : 'updated')." skill {$slug} ({$skill->name})");
        }
    }

    /** @param  array{name: string, description?: ?string, skills?: list<string>, families?: list<string>, tools?: list<string>}  $data */
    private function role(mixed $owner, string $slug, array $data): AssistantRole
    {
        $role = AssistantRole::firstOrNew(['owner_user_id' => $owner->getKey(), 'slug' => $slug]);
        $created = ! $role->exists;
        $role->fill(['name' => $data['name'], 'description' => $data['description'] ?? null]);
        if ($created || $role->isDirty()) {
            $role->save();
            $this->say(($created ? 'created' : 'updated')." role {$slug} ({$role->name})");
        }

        $skills = collect($data['skills'] ?? [])->map(function (string $skill) use ($owner): int {
            return AssistantSkill::where('owner_user_id', $owner->getKey())->where('slug', $skill)->value('id')
                ?? throw new RuntimeException("Role: no skill {$skill} of the owner.");
        });
        $families = $data['families'] ?? [];
        $tools = McpTool::query()->where('server', McpTool::OPENSIM)
            ->where(fn ($query) => $query->whereIn('family', $families)->orWhereIn('name', $data['tools'] ?? []))
            ->pluck('id', 'name');
        $unknown = array_diff($data['tools'] ?? [], $tools->keys()->all());
        throw_if($unknown, new RuntimeException('Role: no tool '.implode(', ', $unknown).'.'));

        $this->report("role {$slug}: skills", $role->skills()->sync($skills->all()));
        $this->report("role {$slug}: tools", $role->tools()->sync($tools->values()->all()));

        return $role;
    }

    /**
     * @param  array{name?: string, about?: string, roles?: list<string>, avatar?: array<string, mixed>}  $data
     * @param  array<string, AssistantRole>  $roles
     */
    private function assistant(mixed $owner, string $slug, array $data, array $roles): void
    {
        $assistant = Assistant::where('slug', $slug)->first();
        if (! $assistant) {
            $assistant = Assistant::create(['name' => $data['name'] ?? $slug, 'slug' => $slug, 'owner_id' => $owner->getKey()]);
            $this->say("created assistant {$slug} (id {$assistant->id}, {$assistant->name})");
        } elseif (isset($data['name']) && $assistant->name !== $data['name']) {
            $this->say("renamed assistant {$slug}: {$assistant->name} -> {$data['name']}");
            $assistant->update(['name' => $data['name']]);
        }

        if (isset($data['about']) && trim((string) $assistant->option('ai.notes')) !== trim($data['about'])) {
            $options = $assistant->options ?? [];
            data_set($options, 'ai.notes', trim($data['about']));
            $assistant->update(['options' => $options]);
            $this->say("assistant {$slug}: about text set (".mb_strlen(trim($data['about'])).' characters)');
        }

        if (array_key_exists('roles', $data)) {
            $wanted = collect($data['roles'])->map(fn (string $role): int => ($roles[$role] ?? AssistantRole::where('owner_user_id', $owner->getKey())->where('slug', $role)->first()
                ?? throw new RuntimeException("Assistant {$slug}: no role {$role}."))->getKey());
            $others = $assistant->roles()->where('owner_user_id', '!=', $owner->getKey())->pluck('assistant_roles.id');
            $this->report("assistant {$slug}: roles", $assistant->roles()->sync($wanted->merge($others)->all()));
        }

        if (isset($data['avatar'])) {
            $avatar = AssistantAvatar::firstOrNew([
                'assistant_id' => $assistant->id,
                'login_uri' => $data['avatar']['login_uri'],
                'first_name' => $data['avatar']['first_name'],
                'last_name' => $data['avatar']['last_name'],
            ]);
            if (! $avatar->exists) {
                $avatar->fill(['password' => '', 'connector_url' => $data['avatar']['connector_url'], 'enabled' => true])->save();
                $this->say("created avatar {$avatar->id} of {$slug} ({$avatar->label})");
            }
        }
    }

    private function removeRole(mixed $owner, string $slug): void
    {
        $role = AssistantRole::where('owner_user_id', $owner->getKey())->where('slug', $slug)->first();
        if ($role) {
            $role->delete();
            $this->say("removed role {$slug} ({$role->name})");
        }
    }

    /** @param  array{attached: array<int>, detached: array<int>, updated: array<int>}  $changes */
    private function report(string $what, array $changes): void
    {
        if ($changes['attached'] || $changes['detached']) {
            $this->say("{$what}: +".count($changes['attached']).' -'.count($changes['detached']));
        }
    }

    /** Prints a change; it is logged once the transaction is committed. */
    private function say(string $line): void
    {
        $this->line(($this->option('dry-run') ? '[dry run] ' : '').$line);
        $this->changes[] = $line;
    }
}
