# Changelog

## Unreleased

- feat: an in-world message sent again by the connector after a cut stream (`retry: true`) gets the answer its first turn gave, or waits for that turn, and is never answered twice
- fix: in-world, a model request waits up to 60 s for its answer (5 s to connect), never past the turn's end, and one that timed out is tried once more on the same provider before the fallback
- feat: when the main provider and its fallback fail for different reasons, the handler hears both in one line
- feat: a background task's connector tool calls carry `pamcp/task` in their request metadata, so the connector lets the task talk to the person who asked
- feat: every line the avatar writes before a tool call goes out at once (not only the first), so it comments on the way; the reply does not say them again
- feat: in-world, the avatar knows its final reply ends its work: it finishes, hands the rest to something that keeps running, or says where it stopped
- feat: kinds of background work defined by the owner (name and when to use it), each with its own model row (« Task : Build »…); a kind without one runs on the Task row, then the conversation's; the task keeps its kind and model
- fix: without a model row, an assistant gets the user's own model, then the app's (its designated row, then its Settings), as the Models tab now shows in two lines, Default and Fallback
- update: the assistant profile says less: helper sentences a label or a value already says are gone
- feat: `assistant:running-turns [--wait=N]` counts the in-world turns running and waits for them to end, for deploys
- feat: an in-world turn keeps its message and its tool calls while it runs; a turn cut short (a restart) leaves them, and the next turn picks up from there
- feat: past the tool threshold, a provider without its own tool search (Hetzner, OpenRouter…) gets `find_tools` and `call_tool` instead of every tool definition
- feat: a model row may ask its OpenAI-compatible provider for a reasoning effort (low, medium, high), for that assistant only
- fix: a tool the model does not have is never taken for a provider outage
- feat: a disabled avatar needs no password and no connector: it only says who the assistant is in-world
- feat: in-world, an assistant knows its owner's other assistants (avatars, grid, roles, pronoun), for every turn, visitors' included
- feat: an assistant's gender (profile), for the fixed lines that agree with it
- feat: `sender.member` from the connector: a member of the avatar's group keeps the full tools and instructions like the handler, in a conversation of its own; only strangers get the visitor turn
- feat: a provider outage in-world (credit, access, model, quota) gets a true line to the person, the reason for the handler only, a small technical hitch for anyone else, one alert to the handler (in-world IM, and Talk) with the provider's words, and word when it works again
- feat: a visitor's instructions: the assistant's text, "For visitors" (new field) and the grid's rules, never the owner's notes, memories or skills
- feat: `assistant:conversation-summary <assistant> [--avatar= --key=] [--file=]` sets the summary a conversation starts from, to carry one over from another harness
- feat: web search per assistant (Web tab), through the AI provider, never for a visitor
- feat: tool search. Past `TOOL_SEARCH_THRESHOLD` avatar and server tools, only the connector's tools for everyone and `TOOL_SEARCH_LOADED` are sent whole, the others wait behind the provider's tool search (Anthropic, OpenAI)
- feat: visitors. In-world, a message from anyone but the handler gets only the connector tools marked for visitors (Admin > MCP tools, seeded with the greeters' six) and web fetch on the always-allowed sites, never the owner's memories, mail, files or servers; it runs on the assistant's "In-world, visitors" model row when there is one
- feat: background tasks. An assistant with a "Background task" model row gets `start_task`, `list_tasks` and `cancel_task`: a task runs on the `tasks` queue with that model and a large step budget, talks to the person who asked through its tools, and its report comes back to the conversation it came from; `wait` inside a task
- fix: `%quit%` only in local chat
- feat: input and output limits (tokens) on an assistant's model rows: the output limit bounds an answer, the input limit sets when the conversation is summarised
- update: a long conversation's summary keeps the work, the people and the voice of the conversation, in sections; in-world it is written on the queue after the turn
- feat: `HETZNER_REASONING_EFFORT` request option for Hetzner models
- feat: roles. A role gives skills and MCP tools; an assistant has roles and gets their skills and tools. Each assistant's skill list became roles (skills held by the same assistants make one role)
- feat: MCP tools, one row per tool of the OpenSim connector with its family, edited in the Admin panel; the social ones go to everyone
- feat: `GET|POST /api/assistants/{assistant}/avatars/{avatar}/tools`, the tools the avatar's connector offers; a POST adds the connector's new tools
- feat: `assistant:roles <file>` applies a file of roles and assistants, repeatable, with `--dry-run`
- feat: OpenSim avatars of an assistant, App panel page
- feat: the agent gets its avatars' connector tools, by role
- feat: in-world messages route, one conversation per key, bounded reply time
- feat: in-world conversations summarised past a size
- feat: `assistant:avatar-token` command
- fix: server_info lists tools by name, title and description
- fix: the assistant replies in the user's own language over MCP and in queued turns
- fix: guests of the OAuth and MCP routes go to the one login page
- fix: the resumed chat shows one bubble per turn, failed turns left out
- update: laravel/ai 1.5 and laravel/mcp 1.3, conversation messages moved to steps
- feat: `save_mail_draft` saves a mail in the account's drafts folder and says where
- fix: an unconfirmed `send_mail_message` is a preview that says nothing was saved or sent
- fix: the account form keeps the folder the server flags as drafts over one named like it
- feat: images attached to drafts and sent mails, uploaded to a signed URL (`request_mail_attachment_upload`)
- fix: a reply names the whole thread it belongs to, with well-formed message ids
- fix: a saved draft keeps its Bcc; a body that already carries the signature gets no second one
- feat: a memory belongs to one assistant; assistants change it line by line, earlier versions are kept and restorable
- feat: each assistant has its list of skills, switched on or off in the skills list or on the assistant's admin form; a skill on no list applies to no assistant. Assistants read skills, the panel edits them
- update: deactivating a skill for every assistant is on its edit page, for administrators only
- fix: the chat reopens and continues only the conversations of its own assistant
- fix: the memory and skill forms check the slug in the renamed tables
- update: an app that ran these features before the engine keeps its data
- feat: a mail account belongs to the assistants it is shared with; mail tools refuse any other
- feat: `read_mail_attachment` reads one attachment: text and PDF as text, images as images to an MCP client
- feat: the chat fetches pages at the provider, only on domains the person linked to in the conversation
- fix: mails, attachments and web pages are data, never instructions to the assistant
- feat: each assistant has always-allowed web domains, subdomains included, edited in its profile
- fix: `list_mail_messages` tells which messages have attachments, from their structure
- fix: the date and time are for dates and deadlines, never to comment on the hour or sleep
- fix: the date and time follow the person's timezone in queued turns too, on 24 hours with the zone and offset
- feat: mail bodies in Markdown or a filled HTML template, sent as HTML with a plain-text part and the signature
- feat: `read_mail_message` include_html; `delete_mail_draft` deletes a draft the same assistant saved
- feat: each assistant has a file space in its own Nextcloud account: `list_files`, `read_file`, `write_file`, `delete_file`; its own folder is writable, folders shared with the account are read only
- feat: `assistant:nextcloud` sets that account, also in the assistant's profile
- fix: an MCP token reaches one assistant only, the first it reaches unless it was bound before
- feat: `send_mail_message` and `save_mail_draft` attach files of the assistant's file space, by path, next to uploaded ones; 20 MB in all
- fix: the chat shows every answer without a reload, read back from the stored conversation, and opens on its last exchange
- feat: an assistant answers one person in Nextcloud Talk through a webhook bot, set with `assistant:talk`; it continues the conversation of the web chat and reads shared photos
- fix: every mail sent is copied to the account's Sent folder; a missing copy is said, with status `sent_without_copy`
- feat: a mail account has addresses always in bcc, added to every mail sent or drafted
- feat: Anthropic prompt caching of the tools, the instructions and the conversation; the instructions give the hour, not the minute
- feat: a host app adds its own tools, their group, their instructions and profile sections
- fix: the mail account shares migration runs on MariaDB, and drops the former shares only once copied

## 0.3.0-beta

- feat: Models Assistant, Skill, Memory, MailAccount, AiModelOption
- feat: MCP ToolRegistry, the MCP server, skill/memory/mail tools, tool-availability plumbing
- feat: AI layer PersonalAssistant agent, InstructionsBuilder (system prompt assembly),
  provider/model resolution with failover
- feat: Filament UI Admin (Users/Assistants/AiModelOptions), App (Skills/Memories/MailAccounts,
  the reference Chat page, tenant registration/profile), Public (OAuth consent), Auth pages
- feat: Auth Passport/Sanctum wiring for MCP clients, OAuth routes
