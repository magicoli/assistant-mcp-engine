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
            'name' => 'Infos du serveur',
            'summary' => 'Montre la version et les outils de ce serveur.',
        ],
        'get_connection_info' => [
            'name' => 'Infos de connexion',
            'summary' => 'Explique comment connecter un client IA à cet assistant.',
        ],
        'list_mail_accounts' => [
            'name' => 'Comptes mail',
            'summary' => 'Liste les comptes mail que l\'assistant peut utiliser.',
        ],
        'list_mail_messages' => [
            'name' => 'Liste des mails',
            'summary' => 'Liste les messages d\'un dossier mail.',
        ],
        'read_mail_message' => [
            'name' => 'Lire un mail',
            'summary' => 'Lit un message en entier.',
        ],
        'read_mail_attachment' => [
            'name' => 'Lire une pièce jointe',
            'summary' => 'Lit une pièce jointe : texte, PDF ou image.',
        ],
        'send_mail_message' => [
            'name' => 'Envoyer un mail',
            'summary' => 'Montre d\'abord le mail, l\'envoie seulement après accord.',
        ],
        'save_mail_draft' => [
            'name' => 'Enregistrer un brouillon',
            'summary' => 'Enregistre un mail dans les brouillons du compte, sans l\'envoyer.',
        ],
        'delete_mail_draft' => [
            'name' => 'Supprimer un brouillon',
            'summary' => 'Supprime un brouillon que l\'assistant a lui-même enregistré.',
        ],
        'request_mail_attachment_upload' => [
            'name' => 'Joindre un fichier',
            'summary' => 'Prépare l\'envoi d\'un fichier à joindre à un mail.',
        ],
        'move_mail_message' => [
            'name' => 'Déplacer un mail',
            'summary' => 'Déplace un message dans un autre dossier.',
        ],
        'get_skill' => [
            'name' => 'Lire un savoir-faire',
            'summary' => 'Lit un savoir-faire quand il s\'applique à la conversation.',
        ],
        'get_memory' => [
            'name' => 'Lire un souvenir',
            'summary' => 'Lit un des souvenirs de l\'assistant.',
        ],
        'create_memory' => [
            'name' => 'Nouveau souvenir',
            'summary' => 'Note ce qui vaut la peine d\'être retenu, sur une nouvelle fiche.',
        ],
        'update_memory' => [
            'name' => 'Compléter un souvenir',
            'summary' => 'Ajoute ou corrige une ligne d\'un souvenir.',
        ],
        'list_files' => [
            'name' => 'Fichiers',
            'summary' => 'Liste les fichiers du dossier de l\'assistant et des dossiers partagés avec lui.',
        ],
        'read_file' => [
            'name' => 'Lire un fichier',
            'summary' => 'Lit un fichier : texte, PDF ou image.',
        ],
        'write_file' => [
            'name' => 'Écrire un fichier',
            'summary' => 'Écrit un fichier texte dans le dossier de l\'assistant.',
        ],
        'upload_file' => [
            'name' => 'Envoyer un fichier',
            'summary' => 'Envoie un fichier à un service connecté.',
        ],
        'share_to_talk' => [
            'name' => 'Partager dans Talk',
            'summary' => 'Joint un fichier à la conversation Talk.',
            'unavailable_reason' => 'Seulement dans une conversation Talk.',
        ],
        'delete_file' => [
            'name' => 'Supprimer un fichier',
            'summary' => 'Met à la corbeille un fichier du dossier de l\'assistant.',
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
