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
            'name' => 'Serverinfo',
            'summary' => 'Toont de versie en de tools van deze server.',
        ],
        'get_connection_info' => [
            'name' => 'Verbindingsinfo',
            'summary' => 'Legt uit hoe je een AI-client met deze assistent verbindt.',
        ],
        'list_mail_accounts' => [
            'name' => 'Mailaccounts',
            'summary' => 'Toont de mailaccounts die de assistent mag gebruiken.',
        ],
        'list_mail_messages' => [
            'name' => 'Maillijst',
            'summary' => 'Toont de berichten van een mailmap.',
        ],
        'read_mail_message' => [
            'name' => 'Mail lezen',
            'summary' => 'Leest één bericht helemaal.',
        ],
        'read_mail_attachment' => [
            'name' => 'Bijlage lezen',
            'summary' => 'Leest een bijlage: tekst, pdf of afbeelding.',
        ],
        'send_mail_message' => [
            'name' => 'Mail versturen',
            'summary' => 'Toont eerst de mail en verstuurt hem pas na akkoord.',
        ],
        'save_mail_draft' => [
            'name' => 'Concept bewaren',
            'summary' => 'Bewaart een mail bij de concepten van het account, zonder te versturen.',
        ],
        'delete_mail_draft' => [
            'name' => 'Concept verwijderen',
            'summary' => 'Verwijdert een concept dat de assistent zelf bewaarde.',
        ],
        'request_mail_attachment_upload' => [
            'name' => 'Bestand bijvoegen',
            'summary' => 'Bereidt het uploaden van een bijlage voor een mail voor.',
        ],
        'move_mail_message' => [
            'name' => 'Mail verplaatsen',
            'summary' => 'Verplaatst een bericht naar een andere map.',
        ],
        'get_skill' => [
            'name' => 'Vaardigheid lezen',
            'summary' => 'Leest een vaardigheid wanneer die van toepassing is.',
        ],
        'get_memory' => [
            'name' => 'Herinnering lezen',
            'summary' => 'Leest een van de herinneringen van de assistent.',
        ],
        'create_memory' => [
            'name' => 'Nieuwe herinnering',
            'summary' => 'Noteert iets om te onthouden, op een nieuwe kaart.',
        ],
        'update_memory' => [
            'name' => 'Herinnering bijwerken',
            'summary' => 'Voegt een regel toe aan een herinnering of verbetert er een.',
        ],
        'list_files' => [
            'name' => 'Bestanden',
            'summary' => 'Toont de bestanden van de map van de assistent en van de gedeelde mappen.',
        ],
        'read_file' => [
            'name' => 'Bestand lezen',
            'summary' => 'Leest een bestand: tekst, pdf of afbeelding.',
        ],
        'write_file' => [
            'name' => 'Bestand schrijven',
            'summary' => 'Schrijft een tekstbestand in de eigen map van de assistent.',
        ],
        'upload_file' => [
            'name' => 'Bestand uploaden',
            'summary' => 'Stuurt een bestand naar een gekoppelde dienst.',
        ],
        'share_to_talk' => [
            'name' => 'Delen in Talk',
            'summary' => 'Voegt een bestand toe aan het Talk-gesprek.',
            'unavailable_reason' => 'Alleen in een Talk-gesprek.',
        ],
        'delete_file' => [
            'name' => 'Bestand verwijderen',
            'summary' => 'Zet een bestand uit de map van de assistent in de prullenbak.',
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
