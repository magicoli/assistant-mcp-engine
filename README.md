# Assistant MCP Engine

![Version](https://img.shields.io/badge/Version-0.3.0--beta-lightgrey)
![PHP](https://img.shields.io/badge/PHP-8.3%2B-777bb4)
![Laravel](https://img.shields.io/badge/Laravel-12-ff2d20)
[![License](https://img.shields.io/badge/License-AGPL--3.0--or--later-green)](LICENSE)

Reusable Filament/MCP engine for AI personal-assistant apps — auth, memory, skills, mail,
AI-provider resolution, and MCP service internals (server, tools, tool registry). Extracted from
[personal-assistant-mcp](https://github.com/magicoli/personal-assistant-mcp) so it can be shared
with other consumers (starting with `bokit-light`) without duplicating this logic.

Not included: any product-specific domain (e.g. booking/PMS logic) or the consuming app's own
`User` model — a consumer implements `Magicoli\AssistantMcpEngine\Contracts\AssistantUser` on its
own `User` model instead of the engine shipping one.

## What ships here

- **Models**: `Assistant`, `AssistantRole`, `Skill`, `McpTool`, `Memory`, `MailAccount`, `AiModelOption`.
- **MCP**: `ToolRegistry`, the MCP server, skill/memory/mail tools, tool-availability plumbing.
- **AI layer**: `PersonalAssistant` agent, `InstructionsBuilder` (system prompt assembly),
  provider/model resolution with failover.
- **Filament UI**: Admin (Users/Assistants/McpTools/AiModelOptions), App (Roles/Skills/Memories/MailAccounts,
  the reference Chat page, tenant registration/profile), Public (OAuth consent), Auth pages.
- **Auth**: Passport/Sanctum wiring for MCP clients, OAuth routes.
- **Roles**: what an assistant does. A role gives skills and MCP tools; an assistant has one or more
  roles and gets their skills and tools. `php artisan assistant:roles <file>` applies a file of roles
  and assistants, the same way each time.
- **OpenSim avatars**: an assistant's avatars (App panel), the tools of its roles served to their
  connector, and the in-world messages route.

## The do-not-follow list of a grid

A grid run by w4os-engine keeps the list of the people who asked its AIs not to follow them, and tells each
AI it declared. To share it:

1. On the grid: `w4os-api POST /grids/GRID/do-not-follow/clients name=NAME url=https://this.app/api/grids/GRID/do-not-follow`,
   which gives a key and a secret, once.
2. Here: `php artisan assistant:grid GRID --url=https://grid.example.org/api --login-uri=http://grid.example.org:8002`
   asks for both and reads the list.

What someone asks an assistant of that grid (`forget_person`) is passed on to the grid; what the grid says is
applied to every assistant. Notices missed are read again from the grid, within an hour. A private message
from someone ignored never changes the grid's list: only the assistants of that owner hear them again.

## A host app's own tools

- `config('assistant-mcp-engine.tools')`: tool classes offered after the engine's own, over MCP and in
  the chat. Their `group()` returns a case of an enum implementing `AssistantToolGroup`.
- `config('prompts.app')`: what the assistant must know to use them.
- `EditAssistantProfile::appSections()`: settings added to the assistant's profile page, from a subclass
  registered with `->tenantProfile()`.

## File space and Nextcloud Talk

With `NEXTCLOUD_URL` set, each assistant can have its own Nextcloud account, set on its profile page
or with `php artisan assistant:nextcloud {assistant}`: the file tools read what that account sees and
write in the assistant's own folder only.

`php artisan assistant:talk {assistant}` makes the assistant answer one person in Nextcloud Talk,
through a webhook bot that calls `POST /api/talk/{assistant}`. Answers run on the queue. During a
Talk turn, the `share_to_talk` tool attaches a file of the file space to the conversation, shared by
the assistant's own Nextcloud account as Talk's attach button does; that account must be a
participant of the conversation.

An external MCP server of an assistant (`assistant_mcp_servers`) with `nextcloud_account` set signs in
with the assistant's Nextcloud login and app password (HTTP Basic), for servers such as
nextcloud-mcp-server in `multi_user_basic` mode. Otherwise it sends its `token` as a bearer token,
or, with `token_type` set to `basic`, a `login:password` token as HTTP Basic (WordPress application
passwords, for example).

The `upload_file` tool sends a file of the assistant's file space to one of its servers, as a multipart
POST to a path on that server's host (scheme, host and port of its `url`), signed the same way: the
file goes from storage to the service, never through the model.

## Models and keys

An assistant's profile page has a **Models** table: one row per use (conversation, failover, summary)
and place (everywhere, web chat, Talk, in-world), with a provider and one of the admin's curated
models. A row for one place wins there over the row for everywhere; a use without a row falls back
to the owner's own choice, then the app's. A summary without a row uses the conversation's models.
Only providers with a key, the server's or the assistant's own, can be picked.

Its **Keys** table has one row per provider: the key in use (the assistant's own, the server's, or
none) and the assistant's own key, masked with a button to show it; an emptied field removes it. A
key can also be piped into `php artisan assistant:provider-key {assistant} {provider}` (`--forget`
removes it).

## Web access

An assistant opens the pages of its always-allowed sites and of the links the person wrote, never of
links found in a mail, a page or a tool result; a short yes to the one link it showed counts too. The
engine opens them itself (`web_fetch`), whatever model answers and with or without an avatar: an avatar's
connector does not. The owner's links hold on every channel and for background tasks.

An assistant that reads the web freely (a setting, off by default) also opens the addresses it found itself in
a search or on a page, exactly as they were given, and the home page of any site. A page of an unknown site says
so. An address the assistant writes itself on such a site, or a link from a mail or a visitor, still needs the
person: that is how private data could be carried out. It always searches through the engine.

With web search on, it can also search: through the provider answering when it has a search, through the
engine's own (`search_web`) otherwise. The engine's search uses TinyFish, without a key; `WEB_SEARCH_URL`
sets another MCP server with the same `search` tool.

## OpenSim avatars

Each avatar runs in a connector (opensim-metaverse2mcp) that serves its tools over MCP. The
connector offers only the tools of the assistant's roles, read at start and on reload:

```
GET /api/assistants/{assistant}/avatars/{avatar}/tools
→ {"roles": ["builder"], "allow": ["build_apply", "chat", …], "team": ["Julia Turing", …]}
```

"team" names the enabled avatars of the same owner's assistants: the connector tells colleagues from
visitors with it.

Each tool is an `McpTool` row of the "opensim" server, with its family, seeded from
`database/data/opensim-mcp-tools.php` and edited in the Admin panel; the social ones go to every
assistant. A `POST` with `{"tools": [{"name": "…", "description": "…"}]}` also lists what the
connector has: an unknown tool is added, in no family and no role, so it reaches nobody until a role
takes it. Whatever drives the avatar
(the engine itself or another brain) gets the tools through the connector, so this one list applies
to both.

The connector forwards what the avatar hears to:

```
POST /api/assistants/{assistant}/avatars/{avatar}/messages
{"conversation": "im-<uuid>", "channel": "im", "sender": {"name": "…", "id": "<uuid>"}, "text": "…"}
→ {"reply": "…", "status": "ok", "conversation_id": "…", "elapsed_ms": 1234}
```

The connector's token comes from `php artisan assistant:avatar-token {avatar}` (printed once); it
reaches these routes for that avatar only. The reply may carry the connector's markers `%not_for_me%`
and `%quit%`.

A connector that sends `Accept: application/x-ndjson` reads the answer as one `{"type": "reply", …}`
line with the fields above. The avatar works silently (the connector shows it typing) and answers once:
what the model writes before its tools reaches no one. It announces only a job it hands to a background
task, and the end of that task makes it answer by itself, in the same place.

A connector that adds `"delivery": "push"` and its own message `"id"` gets `202 {"status": "queued",
"turn": "…"}` at once: the turn runs on the queue as long as the work takes, with no limit of its own
(each model step and each tool keep theirs; an emergency stop after an hour), and its lines come back to
the connector's MCP tool `pamcp_turn_output` (never shown to the model; `"type": "text"` is kept in the
contract, not sent today):
`{"turn", "seq", "conversation", "channel", "type": "text"|"reply", "text", "reply", "status": "ok"|"failed",
"error", "messages": [ids answered]}` (a failed reply's `error` holds the provider's own words, for the
connector's logs only; `reply` is already the excuse to say, and `"system": true` marks a reply the model did
not write, which the connector marks before it says it and the agent's thread notes; `"subtask": true` marks the
reply of a turn that started a background task), in order, from 1 per turn, tried again for ten minutes when the connector
does not answer. The same `id` sent again gets the same turn. A message that comes while its
conversation runs a turn is answered as soon as that turn ends, with the others that came meanwhile, in
one reply. A `[route]` progress note is still answered in the request.

The queued turns need their own worker, on several processes so a long turn never makes another avatar
wait (one avatar runs at most `IN_WORLD_PER_AVATAR`, 2, turns at once: keep it under the number of
processes), on a connection whose `retry_after` is longer than the emergency stop:
`php artisan queue:work <connection> --queue=in-world --timeout=3600` (`IN_WORLD_QUEUE_CONNECTION`,
`IN_WORLD_QUEUE`, `IN_WORLD_QUEUED_TIMEOUT`), with `--max-jobs=1`: a long turn with photos takes the process
to about 150 MB, which it gives back only when it restarts. A stop lets a running turn end first (supervisor
`stopwaitsecs` of the same hour); `php artisan assistant:in-world-recover` starts again the messages a
dead worker left waiting.

Environment:

- `OPENAI_COMPATIBLE_URL`, `OPENAI_COMPATIBLE_API_KEY`, `OPENAI_COMPATIBLE_REASONING_EFFORT`: an
  OpenAI-compatible provider such as Hetzner Inference (`https://inference.hetzner.com/v1`).
- `IN_WORLD_TOOLS_UNTIL` (80), `IN_WORLD_ANSWER_BY` (145), `IN_WORLD_MODEL_TIMEOUT` (30),
  `IN_WORLD_MAX_STEPS` (30): the time budget of a reply, in seconds from the request start, under
  the web server's request limit.
- `IN_WORLD_COMPACT_AT` (240000), `IN_WORLD_KEEP` (60000): past this many characters a conversation's
  older messages are summarised, the last ones kept verbatim.
- `TALK_MODEL_TIMEOUT` (180): how long each model call of a Talk turn may take, in seconds, under
  the job's own limit (280).

See the consuming app's own `dev/project_assistant_mcp_engine_split.md` for the extraction
rationale and sequence this package is step 2 of.
