# Changelog

## Unreleased

- feat: OpenSim avatars of an assistant, App panel page
- feat: the agent gets its avatars' connector tools, by role
- feat: in-world messages route, one conversation per key, bounded reply time
- feat: in-world conversations summarised past a size
- feat: `assistant:avatar-token` command

## 0.3.0-beta

- feat: Models Assistant, Skill, Memory, MailAccount, AiModelOption
- feat: MCP ToolRegistry, the MCP server, skill/memory/mail tools, tool-availability plumbing
- feat: AI layer PersonalAssistant agent, InstructionsBuilder (system prompt assembly),
  provider/model resolution with failover
- feat: Filament UI Admin (Users/Assistants/AiModelOptions), App (Skills/Memories/MailAccounts,
  the reference Chat page, tenant registration/profile), Public (OAuth consent), Auth pages
- feat: Auth Passport/Sanctum wiring for MCP clients, OAuth routes
