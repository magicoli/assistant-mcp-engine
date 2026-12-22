<?php

return [

    /*
    |--------------------------------------------------------------------------
    | General settings class
    |--------------------------------------------------------------------------
    |
    | The consuming app's own spatie/laravel-settings class (see settings()' own docblock,
    | app/Support/settings.php) — the engine doesn't own it, same reasoning as AssistantUser not
    | owning the app's own User model. Override only if the consumer doesn't keep it at the
    | conventional App\Settings\GeneralSettings path.
    |
    */

    'general_settings_class' => 'App\\Settings\\GeneralSettings',

    /*
    |--------------------------------------------------------------------------
    | Admin panel id
    |--------------------------------------------------------------------------
    |
    | The Filament panel id of the consuming app's own admin panel — the engine doesn't own
    | that panel's provider class (same reasoning as general_settings_class above), so it's
    | compared as a plain string (see ToolsWidget::mount()) instead of importing a concrete
    | PanelProvider. Override only if the consumer's admin panel id isn't 'admin'.
    |
    */

    'admin_panel_id' => 'admin',

    /*
    |--------------------------------------------------------------------------
    | Assistant resolution strategy
    |--------------------------------------------------------------------------
    |
    | How Assistant::current() finds the current Assistant:
    |
    | - 'tenant' (default): the Assistant behind the current panel tenant, one per tenant.
    | - 'user': the signed-in user's own Assistant (owner_id), created on first access,
    |   whichever tenant is open.
    |
    */

    'resolve_assistant_by' => 'tenant',

    /*
    |--------------------------------------------------------------------------
    | Tenant model
    |--------------------------------------------------------------------------
    |
    | The host's tenant model, with the 'tenant' strategy, when it is not Assistant itself. Null
    | means the panel's tenant is the Assistant.
    |
    */

    'tenant_model' => null,

    /*
    |--------------------------------------------------------------------------
    | Tenant → Assistant relation
    |--------------------------------------------------------------------------
    |
    | With tenant_model: the relation or accessor on the tenant model that returns its
    | Assistant, 'assistant' for a plain hasOne.
    |
    */

    'tenant_assistant_relation' => null,

    /*
    |--------------------------------------------------------------------------
    | Tenant slug attribute
    |--------------------------------------------------------------------------
    |
    | With tenant_model: the attribute of the tenant record that Assistant::oauthUrl() uses as slug.
    |
    */

    'tenant_slug_attribute' => 'slug',

    /*
    |--------------------------------------------------------------------------
    | Avatar tools
    |--------------------------------------------------------------------------
    |
    | The connector tools an avatar offers the agent: 'always', the tools of its role, and the
    | avatar's own extra tools. Never the whole connector list: every tool definition is sent
    | with every request. A name the connector does not offer is skipped.
    |
    */

    'avatar_tools' => [
        // Without these the model loses track of where it is and who is around.
        'always' => ['get_status', 'get_camera_state', 'room_read', 'avatars_nearby'],

        'roles' => [
            'host' => [
                'agent_find', 'agent_name_to_uuid', 'chat', 'chat_whisper', 'send_instant_message',
                'follow', 'walk_to', 'fly_to', 'move_by', 'look_at', 'stand', 'sit', 'sit_on_prim_by_name',
                'sit_on_nearest_sittable_prim', 'teleport_to', 'teleport_offer_send', 'friend_list',
                'list_outfits', 'appearance_wear_outfit', 'photo_take', 'prim_list_nearby',
                'prim_find_by_name', 'prim_create', 'prim_set_texture', 'prim_set_scale',
                'prim_set_position', 'animation_start', 'animation_stop', 'estate_get_info',
                'is_adult_interaction_allowed', 'landmark_list', 'teleport_to_landmark',
                // Finding a picture, a landmark or a notecard in its inventory, and giving it.
                'inventory_list', 'bot_task_get', 'inventory_list_retrieve', 'inventory_list_clear',
                'inventory_search', 'inventory_give_item',
                // Its viewer: framed pictures, its heading, what others wear, its profile picture.
                'eyes_look', 'set_camera_heading', 'avatar_appearance_list_worn', 'set_profile_picture',
                // Touching an object, answering its menu, and a home to go back to.
                'prim_touch', 'prim_touch_by_name', 'list_script_dialogs', 'script_dialog_choice',
                'script_dialog_text_input', 'set_home', 'teleport_home',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | In-world messages
    |--------------------------------------------------------------------------
    |
    | A message from a connector is answered within the request, under the web server's request
    | limit (180 s with php-fpm on pam). Times are counted from the request's start:
    | - after 'tools_until' seconds, avatar tools are refused and the model is told to answer now;
    | - after 'answer_by' seconds, no more model step starts and a fixed "ran out of time" reply goes out.
    | 'answer_by' + 'model_timeout' must stay under the request limit, and 'tools_until' + the
    | connector's own tool timeout (60 s) under 'answer_by'.
    |
    | Each conversation keeps its latest messages verbatim; once they pass 'compact_at' characters,
    | the older ones are summarised, keeping the last 'keep' characters as they are. Context size
    | drives latency: about 8 s per model step at 400k tokens, 1.7 s at 70k (GLM 5.3 Flash).
    |
    */

    'in_world' => [
        'tools_until' => (int) env('IN_WORLD_TOOLS_UNTIL', 80),
        'answer_by' => (int) env('IN_WORLD_ANSWER_BY', 145),
        'model_timeout' => (int) env('IN_WORLD_MODEL_TIMEOUT', 30),
        'max_steps' => (int) env('IN_WORLD_MAX_STEPS', 30),
        'max_tokens' => (int) env('IN_WORLD_MAX_TOKENS', 4096),
        'compact_at' => (int) env('IN_WORLD_COMPACT_AT', 240000),
        'keep' => (int) env('IN_WORLD_KEEP', 60000),
    ],

    /*
    |--------------------------------------------------------------------------
    | Viewer eyes
    |--------------------------------------------------------------------------
    |
    | The host of the viewers that show what an avatar sees, reached at 'url' with the token kept in
    | 'token_file'. Without a readable token, no avatar shows a viewer. 'path' is where the web server
    | serves the live view to the browser, once PamCP has allowed it (route assistant-mcp-engine.eyes.auth).
    |
    */

    'eyes' => [
        'url' => env('EYES_URL', 'http://127.0.0.1:9195'),
        'token_file' => env('EYES_TOKEN_FILE'),
        'path' => env('EYES_PATH', '/eyes'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Mail attachments
    |--------------------------------------------------------------------------
    |
    | Files an agent attaches to a mail are first uploaded to a signed URL (see
    | request_mail_attachment_upload), kept on 'disk' for 'keep_hours', then attached by id. Sizes are
    | in bytes: 'max_file_size' per uploaded file, 'max_message_size' for all attachments of one message,
    | those from the assistant's file space included (base64 adds a third on the wire). Only 'types' are
    | accepted as uploads, detected from the content, not from the name.
    |
    */

    'mail_attachments' => [
        'disk' => env('MAIL_ATTACHMENTS_DISK', 'local'),
        'max_file_size' => (int) env('MAIL_ATTACHMENTS_MAX_FILE_SIZE', 10 * 1024 * 1024),
        'max_message_size' => (int) env('MAIL_ATTACHMENTS_MAX_MESSAGE_SIZE', 20 * 1024 * 1024),
        'types' => ['image/jpeg', 'image/png', 'image/gif', 'image/webp'],
        'url_minutes' => 60,
        'keep_hours' => 24,
    ],

    /*
    |--------------------------------------------------------------------------
    | Assistant files
    |--------------------------------------------------------------------------
    |
    | Where each assistant's file space lives: the Nextcloud account set on the
    | assistant (login and app password), reached over WebDAV at this address.
    |
    */

    'files' => [
        'driver' => 'webdav',
        'url' => env('NEXTCLOUD_URL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Host app tools
    |--------------------------------------------------------------------------
    |
    | Tool classes the host app offers after the engine's own, over MCP and in
    | the chat. Each uses HasToolAvailability; its group() returns a case of an
    | enum implementing AssistantToolGroup. What the assistant must know to use
    | them well goes in config('prompts.app').
    |
    */

    'tools' => [],

];
