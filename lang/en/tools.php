<?php

return [
    'label' => 'Tool',
    'plural_label' => 'Tools',
    'widget' => [
        'name' => 'Available tools',
        'description' => 'What this assistant can currently do.',
        'admin_description' => 'Every tool assistants can use — some are conditional, such as needing an active mail account or a specific user role.',
    ],
    'registered' => [
        'server_info' => [
            'name' => 'Server Info',
            'description' => 'Get information about this Personal Assistant MCP server, including available tools, version, and capabilities.',
        ],
    ],
    'groups' => [
        'configure_link' => 'Configure',
        'base' => [
            'label' => 'Base',
        ],
        'mail' => [
            'label' => 'Mail',
            'requirement' => 'Requires an active mail account.',
            'unavailable_reason' => 'No mail account is shared with this assistant yet.',
        ],
        'skill' => [
            'label' => 'Skills',
            'unavailable_reason' => 'No skill applies to this conversation yet.',
        ],
        'memory' => [
            'label' => 'Memories',
            'unavailable_reason' => 'No memory applies to this conversation yet.',
        ],
        'files' => [
            'label' => 'Files',
            'requirement' => 'Requires a Nextcloud account set on the assistant.',
            'unavailable_reason' => 'No Nextcloud account is set for this assistant yet.',
        ],
        'bookings' => [
            'label' => 'Bookings',
        ],
    ],
];
