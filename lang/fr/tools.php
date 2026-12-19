<?php

return [
    'label' => 'Outil',
    'plural_label' => 'Outils',
    'widget' => [
        'name' => 'Outils disponibles',
        'description' => 'Ce que cet assistant peut faire actuellement.',
        'admin_description' => "Tous les outils que les assistants peuvent utiliser — certains sont conditionnels, comme la nécessité d'un compte mail actif ou d'un rôle utilisateur spécifique.",
    ],
    'registered' => [
        'server_info' => [
            'name' => 'Info Serveur',
            'description' => 'Obtenez des informations sur ce serveur MCP Personal Assistant, y compris les outils disponibles, la version et les capacités.',
        ],
    ],
    'groups' => [
        'configure_link' => 'Configurer',
        'base' => [
            'label' => 'Base',
        ],
        'mail' => [
            'label' => 'Mail',
            'requirement' => 'Nécessite un compte mail actif.',
            'unavailable_reason' => "Aucun compte mail n'est encore partagé avec cet assistant.",
        ],
        'skill' => [
            'label' => 'Compétences',
            'unavailable_reason' => 'Aucune compétence ne s\'applique encore à cette conversation.',
        ],
        'memory' => [
            'label' => 'Mémoires',
            'unavailable_reason' => "Aucune mémoire ne s'applique encore à cette conversation.",
        ],
        'files' => [
            'label' => 'Fichiers',
            'requirement' => "Nécessite un compte Nextcloud réglé sur l'assistant.",
            'unavailable_reason' => "Aucun compte Nextcloud n'est encore réglé pour cet assistant.",
        ],
        'bookings' => [
            'label' => 'Réservations',
        ],
    ],
];
