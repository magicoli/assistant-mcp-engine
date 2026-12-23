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
            'name' => 'Server info',
            'summary' => 'Shows the version and the tools of this server.',
        ],
        'get_connection_info' => [
            'name' => 'Connection info',
            'summary' => 'Explains how to connect an AI client to this assistant.',
        ],
        'list_mail_accounts' => [
            'name' => 'Mail accounts',
            'summary' => 'Lists the mail accounts the assistant can use.',
        ],
        'list_mail_messages' => [
            'name' => 'Mail list',
            'summary' => 'Lists the messages of a mail folder.',
        ],
        'read_mail_message' => [
            'name' => 'Read a mail',
            'summary' => 'Reads one message in full.',
        ],
        'read_mail_attachment' => [
            'name' => 'Read an attachment',
            'summary' => 'Reads a mail attachment: text, PDF or image.',
        ],
        'send_mail_message' => [
            'name' => 'Send a mail',
            'summary' => 'Shows the mail first, sends it only after approval.',
        ],
        'save_mail_draft' => [
            'name' => 'Save a draft',
            'summary' => 'Saves a mail in the account\'s drafts, without sending it.',
        ],
        'delete_mail_draft' => [
            'name' => 'Delete a draft',
            'summary' => 'Deletes a draft the assistant saved itself.',
        ],
        'request_mail_attachment_upload' => [
            'name' => 'Attach a file',
            'summary' => 'Prepares the upload of a file to attach to a mail.',
        ],
        'move_mail_message' => [
            'name' => 'Move a mail',
            'summary' => 'Moves a message to another folder.',
        ],
        'get_skill' => [
            'name' => 'Read a skill',
            'summary' => 'Reads a skill when it applies to the conversation.',
        ],
        'get_memory' => [
            'name' => 'Read a memory',
            'summary' => 'Reads one of the assistant\'s memories.',
        ],
        'create_memory' => [
            'name' => 'New memory',
            'summary' => 'Notes something worth remembering, on a new card.',
        ],
        'update_memory' => [
            'name' => 'Update a memory',
            'summary' => 'Adds or corrects one line of a memory.',
        ],
        'list_files' => [
            'name' => 'Files',
            'summary' => 'Lists the files of the assistant\'s folder and of the folders shared with it.',
        ],
        'read_file' => [
            'name' => 'Read a file',
            'summary' => 'Reads a file: text, PDF or image.',
        ],
        'write_file' => [
            'name' => 'Write a file',
            'summary' => 'Writes a text file in the assistant\'s own folder.',
        ],
        'upload_file' => [
            'name' => 'Upload a file',
            'summary' => 'Sends a file to a connected service.',
        ],
        'share_to_talk' => [
            'name' => 'Share to Talk',
            'summary' => 'Attaches a file to the Talk conversation.',
            'unavailable_reason' => 'Only in a Talk conversation.',
        ],
        'delete_file' => [
            'name' => 'Delete a file',
            'summary' => 'Puts a file of the assistant\'s folder in the trash.',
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
