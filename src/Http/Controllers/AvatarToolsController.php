<?php

namespace Magicoli\AssistantMcpEngine\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;
use Magicoli\AssistantMcpEngine\Models\AssistantGrid;
use Magicoli\AssistantMcpEngine\Models\AssistantIgnoredPerson;
use Magicoli\AssistantMcpEngine\Models\McpTool;

/**
 * GET or POST /api/assistants/{assistant}/avatars/{avatar}/tools: the tools the avatar's connector offers,
 * from the assistant's roles and the "always" ones, read by the connector at start and on reload. A
 * POST lists what the connector has: a tool PamCP does not know yet is added, in no family and no role.
 * "ignored" are the people (avatar id and name) who asked not to be listened to (see AssistantIgnoredPerson).
 * "team" names the avatars of the same owner's assistants, so the avatar tells its colleagues from a visitor.
 */
class AvatarToolsController
{
    public function __invoke(Request $request, Assistant $assistant, AssistantAvatar $avatar): JsonResponse
    {
        abort_unless($avatar->acceptsConnector($request->user(), $assistant), 403);

        if ($request->isMethod('post')) {
            $request->validate([
                'tools' => ['required', 'array', 'max:2000'],
                'tools.*.name' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_.-]+$/'],
                'tools.*.description' => ['nullable', 'string'],
            ]);
            $this->register($request->input('tools'), $avatar);
        }

        // The connectors come every few minutes: the grid's own list is read again then, once an hour at most.
        AssistantGrid::forLogin($avatar->login_uri)?->syncLater();

        return response()->json([
            'roles' => $assistant->roles()->orderBy('slug')->pluck('slug')->all(),
            'allow' => $assistant->mcpTools(McpTool::OPENSIM)->pluck('name')->all(),
            'team' => AssistantAvatar::whereRelation('assistant', 'owner_id', $assistant->owner_id)
                ->where('enabled', true)
                ->orderBy('id')
                ->get()
                ->pluck('full_name')
                ->unique()
                ->values()
                ->all(),
            'ignored' => AssistantIgnoredPerson::forConnectors($assistant->owner_id),
        ])->header('Cache-Control', 'no-store');
    }

    /** @param  list<array{name: string, description?: ?string}>  $tools */
    private function register(array $tools, AssistantAvatar $avatar): void
    {
        $known = McpTool::where('server', McpTool::OPENSIM)->pluck('name')->flip();

        foreach ($tools as $tool) {
            if ($known->has($tool['name'])) {
                continue;
            }

            McpTool::create([
                'server' => McpTool::OPENSIM,
                'name' => $tool['name'],
                'description' => Str::limit((string) ($tool['description'] ?? ''), 2000, '') ?: null,
            ]);
            Log::info("MCP tool {$tool['name']} added from the connector of avatar {$avatar->getKey()}: no family, no role yet.");
        }
    }
}
