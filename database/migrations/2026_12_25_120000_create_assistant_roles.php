<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Roles: an assistant has roles, a role gives skills and MCP tools. The tools of the OpenSim connector
 * are seeded, one row each with its family. The skills an assistant had on its list become roles:
 * skills that the same assistants have make one role, so every assistant keeps exactly its skills. A
 * migrated role has every tool, as an avatar had every tool of its connector: the owner trims them
 * afterwards.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mcp_tools', function (Blueprint $table) {
            $table->id();
            // The MCP server that offers the tool, e.g. "opensim" for the OpenSim connector.
            $table->string('server', 32);
            $table->string('name');
            $table->string('family', 32)->nullable();
            $table->text('description')->nullable();
            // Given to every assistant, whatever its roles.
            $table->boolean('always')->default(false);
            $table->timestamps();

            $table->unique(['server', 'name']);
        });

        Schema::create('assistant_roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name');
            $table->string('slug');
            $table->text('description')->nullable();
            $table->timestamps();

            $table->unique(['owner_user_id', 'slug']);
        });

        Schema::create('assistant_role_assistant_skill', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assistant_role_id')->constrained('assistant_roles')->cascadeOnDelete();
            $table->foreignId('assistant_skill_id')->constrained('assistant_skills')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['assistant_role_id', 'assistant_skill_id'], 'assistant_role_assistant_skill_unique');
        });

        Schema::create('assistant_role_mcp_tool', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assistant_role_id')->constrained('assistant_roles')->cascadeOnDelete();
            $table->foreignId('mcp_tool_id')->constrained('mcp_tools')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['assistant_role_id', 'mcp_tool_id']);
        });

        Schema::create('assistant_assistant_role', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assistant_id')->constrained('assistants')->cascadeOnDelete();
            $table->foreignId('assistant_role_id')->constrained('assistant_roles')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['assistant_id', 'assistant_role_id']);
        });

        $now = now();
        foreach (require __DIR__.'/../data/opensim-mcp-tools.php' as $family => $names) {
            DB::table('mcp_tools')->insert(array_map(fn (string $name): array => [
                'server' => 'opensim',
                'name' => $name,
                'family' => $family,
                'always' => $family === 'social',
                'created_at' => $now,
                'updated_at' => $now,
            ], $names));
        }

        $this->skillListsToRoles();

        Schema::drop('assistant_assistant_skill');
    }

    /** Skills held by the same assistants, of the same owner, make one role. */
    private function skillListsToRoles(): void
    {
        $now = now();
        $tools = DB::table('mcp_tools')->where('always', false)->pluck('id');

        $groups = DB::table('assistant_assistant_skill')
            ->join('assistant_skills', 'assistant_skills.id', '=', 'assistant_assistant_skill.assistant_skill_id')
            ->whereNotNull('assistant_skills.owner_user_id')
            ->orderBy('assistant_skills.name')
            ->get(['assistant_skills.id', 'assistant_skills.owner_user_id', 'assistant_skills.name', 'assistant_skills.slug', 'assistant_assistant_skill.assistant_id'])
            ->groupBy('id')
            ->map(fn (Collection $rows): array => [
                'skill' => $rows->first(),
                'assistants' => $rows->pluck('assistant_id')->sort()->values()->all(),
            ])
            ->groupBy(fn (array $entry): string => $entry['skill']->owner_user_id.':'.implode(',', $entry['assistants']));

        foreach ($groups as $group) {
            $skills = $group->pluck('skill');
            $owner = $skills->first()->owner_user_id;

            $roleId = DB::table('assistant_roles')->insertGetId([
                'owner_user_id' => $owner,
                'name' => Str::limit($skills->pluck('name')->implode(', '), 250),
                'slug' => $this->freeSlug($owner, $skills->first()->slug),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('assistant_role_assistant_skill')->insert($skills->map(fn (object $skill): array => [
                'assistant_role_id' => $roleId, 'assistant_skill_id' => $skill->id, 'created_at' => $now, 'updated_at' => $now,
            ])->all());
            foreach ($tools->chunk(200) as $chunk) {
                DB::table('assistant_role_mcp_tool')->insert($chunk->map(fn (int $tool): array => [
                    'assistant_role_id' => $roleId, 'mcp_tool_id' => $tool, 'created_at' => $now, 'updated_at' => $now,
                ])->values()->all());
            }
            DB::table('assistant_assistant_role')->insert(array_map(fn (int $assistant): array => [
                'assistant_id' => $assistant, 'assistant_role_id' => $roleId, 'created_at' => $now, 'updated_at' => $now,
            ], $group->first()['assistants']));
        }
    }

    private function freeSlug(int $owner, string $slug): string
    {
        $candidate = $slug;
        for ($i = 2; DB::table('assistant_roles')->where('owner_user_id', $owner)->where('slug', $candidate)->exists(); $i++) {
            $candidate = "{$slug}-{$i}";
        }

        return $candidate;
    }

    /** Each assistant lists again the user-owned skills of its roles. */
    public function down(): void
    {
        Schema::create('assistant_assistant_skill', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assistant_id')->constrained('assistants')->cascadeOnDelete();
            $table->foreignId('assistant_skill_id')->constrained('assistant_skills')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['assistant_id', 'assistant_skill_id'], 'assistant_assistant_skill_unique');
        });

        $now = now();
        DB::table('assistant_assistant_role')
            ->join('assistant_role_assistant_skill', 'assistant_role_assistant_skill.assistant_role_id', '=', 'assistant_assistant_role.assistant_role_id')
            ->select('assistant_assistant_role.assistant_id', 'assistant_role_assistant_skill.assistant_skill_id')
            ->distinct()
            ->orderBy('assistant_assistant_role.assistant_id')
            ->get()
            ->each(fn (object $row) => DB::table('assistant_assistant_skill')->insert([
                'assistant_id' => $row->assistant_id, 'assistant_skill_id' => $row->assistant_skill_id, 'created_at' => $now, 'updated_at' => $now,
            ]));

        Schema::drop('assistant_assistant_role');
        Schema::drop('assistant_role_mcp_tool');
        Schema::drop('assistant_role_assistant_skill');
        Schema::drop('assistant_roles');
        Schema::drop('mcp_tools');
    }
};
