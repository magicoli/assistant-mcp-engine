<?php

return [
    'label' => 'Assistent',
    'plural_label' => 'Assistenten',
    'name' => 'Naam',
    'slug' => 'Slug',
    'slug_helper' => 'Gebruikt in de eigen URL\'s van deze app en in het MCP-serveradres op de verbindingspagina. Alleen letters, cijfers en koppeltekens.',
    'create' => 'Nieuwe assistent',
    'owner' => 'Eigenaar',
    'notes' => 'Notities voor de assistent',
    'notes_helper' => 'Al het andere dat de assistent zou moeten weten.',
    'skills' => 'Vaardigheden',
    'skills_helper' => 'De vaardigheden die deze assistent gebruikt. Een nieuwe vaardigheid wordt pas gebruikt als ze hier is aangevinkt.',
    'profile_info' => 'Identiteit van de assistent',
    'profile_info_helper' => 'De naam, de foto en de slug die in de URL wordt gebruikt.',
    'instructions' => [
        'title' => 'Een AI-client verbinden',
        'description' => 'Activeer je assistent rechtstreeks vanuit je favoriete AI-chatprogramma.',
        'copy_url' => 'Kopieer de onderstaande URL om de plugin/connector van deze assistent toe te voegen.',
        'clients' => [
            'chatgpt' => [
                'note' => 'Schakel eerst de ontwikkelaarsmodus in onder "Veiligheid en inloggen"',
            ],
        ],
    ],
    'profile' => [
        'title' => 'Assistentprofiel',
        'ai_provider_helper' => 'Overschrijft de app-brede standaard voor deze assistent. Leeg gebruikt de eigen standaard van wie chat, of de app-brede.',
        'ai_failover' => 'Failover',
        'ai_failover_helper' => 'Automatisch geprobeerd als het gekozen model een rate limit of storing raakt. Leeg gebruikt de eigen failover van de app, indien ingesteld.',
        'web_fetch_domains' => 'Altijd toegestane websites',
        'web_fetch_domains_helper' => 'In de chat mag deze assistent pagina\'s op deze domeinen lezen, subdomeinen inbegrepen (example.com dekt ook www.example.com en docs.example.com), naast de links die u in het gesprek schrijft. Eén domein per invoer, zonder https:// en zonder pad.',
        'mcp_title' => 'Een AI-client verbinden',
        'mcp_description' => 'Twee manieren om een MCP-client te verbinden, afhankelijk van wat die ondersteunt.',
        'mcp_oauth_label' => 'Server-URL (OAuth)',
        'mcp_oauth_helper' => 'Voor clients met native OAuth-ondersteuning (Claude, Mistrals Vibe) — plak gewoon deze URL, verder niets nodig.',
        'mcp_config' => 'Clientconfig',
        'mcp_config_helper' => 'Voor clients zonder OAuth-ondersteuning: plak de onderstaande configuratie in het gedeelte "mcpServers" van de JSON-configuratie en vervang YOUR_API_TOKEN door een geldig token.',
        'mcp_token_link' => 'Maak een token aan via de profielpagina.',
        'slug_change_warning_heading' => 'De slug wijzigen verbreekt bestaande clients',
        'slug_change_warning_description' => 'De MCP-server-URL van deze assistent bevat de huidige slug. Een client die al via OAuth verbonden is, moet daarna opnieuw verbinden vanaf deze pagina.',
    ],
];
