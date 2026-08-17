<?php

return [
    'authorize' => [
        'title' => 'Authorize :client',
        'heading' => ':client wants to access your account',
        'signed_in_as' => 'Signed in as :name',
        'scopes_intro' => 'This will allow :client to:',
        'approve' => 'Approve',
        'deny' => 'Deny',
    ],
    'connected_apps' => [
        'section_title' => 'Connected apps',
        'section_description' => 'Third-party apps you\'ve given access to your account.',
        'client' => 'App',
        'scopes' => 'Access',
        'connected_at' => 'Connected',
        'revoke' => 'Revoke',
        'revoked_notification' => 'Access revoked.',
        'empty_heading' => 'No connected apps',
        'empty_description' => 'Apps you authorize through OAuth will show up here.',
    ],
];
