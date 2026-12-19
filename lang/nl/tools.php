<?php

return [
    'label' => 'Tool',
    'plural_label' => 'Tools',
    'widget' => [
        'name' => 'Beschikbare tools',
        'description' => 'Wat deze assistent momenteel kan doen.',
        'admin_description' => 'Alle tools die assistenten kunnen gebruiken — sommige zijn voorwaardelijk, zoals een actief mailaccount of een specifieke gebruikersrol.',
    ],
    'registered' => [
        'server_info' => [
            'name' => 'Server Info',
            'description' => 'Krijg informatie over deze Personal Assistant MCP-server, inclusief beschikbare tools, versie en mogelijkheden.',
        ],
    ],
    'groups' => [
        'configure_link' => 'Configureren',
        'base' => [
            'label' => 'Basis',
        ],
        'mail' => [
            'label' => 'Mail',
            'requirement' => 'Vereist een actief mailaccount.',
            'unavailable_reason' => 'Er is nog geen mailaccount gedeeld met deze assistent.',
        ],
        'skill' => [
            'label' => 'Vaardigheden',
            'unavailable_reason' => 'Nog geen vaardigheid van toepassing op dit gesprek.',
        ],
        'memory' => [
            'label' => 'Herinneringen',
            'unavailable_reason' => 'Nog geen herinnering van toepassing op dit gesprek.',
        ],
        'files' => [
            'label' => 'Bestanden',
            'requirement' => 'Vereist een Nextcloud-account ingesteld op de assistent.',
            'unavailable_reason' => 'Er is nog geen Nextcloud-account ingesteld voor deze assistent.',
        ],
        'bookings' => [
            'label' => 'Boekingen',
        ],
    ],
];
