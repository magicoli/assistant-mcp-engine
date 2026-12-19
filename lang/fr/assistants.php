<?php

return [
    'label' => 'Assistant',
    'plural_label' => 'Assistants',
    'name' => 'Nom',
    'slug' => 'Identifiant',
    'slug_helper' => "Utilisé dans les URL de l'application et dans l'adresse du serveur MCP affichée sur la page de connexion. Lettres, chiffres et tirets uniquement.",
    'create' => 'Nouvel assistant',
    'owner' => 'Propriétaire',
    'notes' => "Notes pour l'assistant",
    'notes_helper' => "Tout ce que l'assistant devrait savoir d'autre.",
    'skills' => 'Compétences',
    'skills_helper' => 'Les compétences que cet assistant utilise. Une nouvelle compétence n\'est pas utilisée tant qu\'elle n\'est pas cochée ici.',
    'profile_info' => "Identité de l'assistant",
    'profile_info_helper' => "Le nom, la photo et l'identifiant utilisé dans son URL.",
    'instructions' => [
        'title' => 'Connecter un client IA',
        'description' => 'Accédez à votre assistant directement depuis votre client de chat IA préféré.',
        'copy_url' => 'Copiez l\'URL ci-dessous pour ajouter le plugin/connecteur de cet assistant.',
        'clients' => [
            'chatgpt' => [
                'note' => 'Activez d\'abord le mode développeur dans « Sécurité et connexion »',
            ],
        ],
    ],
    'profile' => [
        'title' => "Profil de l'assistant",
        'ai_provider_helper' => "Remplace le réglage par défaut de l'application pour cet assistant. Laissé vide, utilise le réglage propre à la personne qui discute, ou celui de l'application.",
        'ai_failover' => 'Failover',
        'ai_failover_helper' => "Essayé automatiquement si le modèle choisi atteint une limite de requêtes ou une panne. Laissé vide, utilise le failover propre à l'application, s'il y en a un.",
        'web_fetch_domains' => 'Sites toujours autorisés',
        'web_fetch_domains_helper' => 'Dans le chat, cet assistant peut lire les pages de ces domaines, sous-domaines compris (example.com couvre aussi www.example.com et docs.example.com), en plus des liens que vous écrivez dans la conversation. Un domaine par entrée, sans https:// ni chemin.',
        'mcp_title' => 'Connecter un client IA',
        'mcp_description' => 'Deux façons de connecter un client MCP, selon ce qu\'il prend en charge.',
        'mcp_oauth_label' => 'URL du serveur (OAuth)',
        'mcp_oauth_helper' => 'Pour les clients avec support OAuth natif (Claude, Vibe de Mistral) — colle simplement cette URL, rien d\'autre à faire.',
        'mcp_config' => 'Config client',
        'mcp_config_helper' => 'Pour les clients sans support OAuth : colle la configuration ci-dessous dans la section « mcpServers » de la configuration JSON, en remplaçant YOUR_API_TOKEN par un jeton valide.',
        'mcp_token_link' => 'Créer un token depuis le profil.',
        'slug_change_warning_heading' => "Changer l'identifiant déconnectera les clients existants",
        'slug_change_warning_description' => "L'URL du serveur MCP de cet assistant inclut son identifiant actuel. Un client déjà connecté via OAuth devra se reconnecter depuis cette page ensuite.",
    ],
];
