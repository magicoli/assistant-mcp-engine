<?php

return [
    'label' => 'Assistant',
    'plural_label' => 'Assistants',
    'name' => 'Name',
    'slug' => 'Slug',
    'slug_helper' => 'Used in this app\'s own URLs and in the MCP server address shown on the connect page. Letters, numbers and hyphens only.',
    'owner' => 'Owner',
    'create' => 'New assistant',
    'notes' => 'Notes for the assistant',
    'notes_helper' => 'Anything else the assistant should know.',
    'skills' => 'Skills',
    'skills_helper' => 'The skills this assistant uses. A new skill is not used until it is ticked here.',
    'profile_info' => 'Assistant Identity',
    'profile_info_helper' => "This assistant's name, picture, and the slug used in its URL.",
    'instructions' => [
        'title' => 'Connect an AI client',
        'description' => 'Access your assistant directly from your favorite AI chat client.',
        'copy_url' => 'Copy the URL below to add this assistant plugin/connector.',
        'clients' => [
            'chatgpt' => [
                'note' => 'Enable developer mode in "Security and login" first',
            ],
        ],
    ],
    'profile' => [
        'title' => 'Assistant profile',
        'ai_provider_helper' => "Overrides the app-wide default for this assistant. Blank uses whoever's chatting own default, or the app-wide one.",
        'ai_failover' => 'Failover',
        'ai_failover_helper' => 'Tried automatically if the chosen model hits a rate limit or outage. Blank uses the app\'s own designated failover, if one is set.',
        'web_fetch_domains' => 'Always-allowed websites',
        'web_fetch_domains_helper' => 'In the chat, this assistant may read pages on these domains, subdomains included (example.com also covers www.example.com and docs.example.com), on top of the links you write in the conversation. One domain per entry, no https:// and no path.',
        'mcp_title' => 'Connect an AI client',
        'mcp_description' => 'Two ways to connect an MCP client, depending on what it supports.',
        'mcp_oauth_label' => 'Server URL (OAuth)',
        'mcp_oauth_helper' => 'For clients with native OAuth support (Claude, Mistral\'s Vibe) — just paste this URL, nothing else needed.',
        'mcp_config' => 'Client config',
        'mcp_config_helper' => 'For clients without OAuth support: paste the configuration below into the "mcpServers" section of the JSON configuration, replacing YOUR_API_TOKEN with a valid token.',
        'mcp_token_link' => 'Create a token from the profile page.',
        'slug_change_warning_heading' => 'Changing the slug will disconnect existing clients',
        'slug_change_warning_description' => "This assistant's MCP server URL includes its current slug. A client already connected via OAuth will need to reconnect from this page afterwards.",
    ],
];
