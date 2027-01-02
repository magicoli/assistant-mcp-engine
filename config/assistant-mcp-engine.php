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
    | In-world messages
    |--------------------------------------------------------------------------
    |
    | A message from a connector is answered within the request, under the web server's request
    | limit (180 s with php-fpm on pam). Times are counted from the request's start:
    | - after 'tools_until' seconds, avatar tools are refused and the model is told to answer now;
    | - after 'answer_by' seconds, no more model step starts and a fixed "ran out of time" reply goes out.
    | - every request (model or tool) ends by 'finish_by', which must stay under the request limit;
    | 'tools_until' + the connector's own tool timeout (60 s) must stay under 'answer_by'.
    | Each model request may wait 'model_timeout' seconds for its answer, 'connect_timeout' to
    | connect; a model request that times out is tried once more when 'retry_min' seconds are left.
    | Without an output limit of its model row, an answer may take 'max_tokens' tokens, room for a
    | model that thinks first; 'paid_ahead_max_tokens' where the main provider holds credit ahead
    | for the longest answer it may give ('paid_ahead_drivers').
    |
    | Each conversation keeps its latest messages verbatim; once they pass 'compact_at' characters,
    | the older ones are summarised, keeping the last 'keep' characters as they are. An assistant whose
    | model row sets an input limit (tokens) gets that limit less 'reserve_tokens' (instructions and
    | tools) instead, and keeps 'keep_tokens', counted at 'chars_per_token'. A summary may take
    | 'summary_timeout' seconds; in-world it runs on the queue, after the turn. Context size
    | drives latency: about 8 s per model step at 400k tokens, 1.7 s at 70k (GLM 5.3 Flash).
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Carrying a job on
    |--------------------------------------------------------------------------
    |
    | An answer that stopped before it was finished (output limit, step limit, or empty) is carried on
    | in its conversation as long as each round runs a tool, at most 'max_rounds' rounds (see CarryOn).
    |
    */

    'carry_on' => [
        'max_rounds' => (int) env('CARRY_ON_MAX_ROUNDS', 10),
    ],

    'in_world' => [
        'tools_until' => (int) env('IN_WORLD_TOOLS_UNTIL', 80),
        'answer_by' => (int) env('IN_WORLD_ANSWER_BY', 145),
        'model_timeout' => (int) env('IN_WORLD_MODEL_TIMEOUT', 60),
        'finish_by' => (int) env('IN_WORLD_FINISH_BY', 170),
        'connect_timeout' => (int) env('IN_WORLD_CONNECT_TIMEOUT', 5),
        'retry_min' => (int) env('IN_WORLD_RETRY_MIN', 20),
        'remark_timeout' => (int) env('IN_WORLD_REMARK_TIMEOUT', 20),
        'max_steps' => (int) env('IN_WORLD_MAX_STEPS', 30),
        'max_tokens' => (int) env('IN_WORLD_MAX_TOKENS', 64000),
        'paid_ahead_max_tokens' => (int) env('IN_WORLD_PAID_AHEAD_MAX_TOKENS', 4096),
        'paid_ahead_drivers' => ['openrouter'],
        'compact_at' => (int) env('IN_WORLD_COMPACT_AT', 240000),
        'keep' => (int) env('IN_WORLD_KEEP', 60000),
        'reserve_tokens' => (int) env('IN_WORLD_RESERVE_TOKENS', 60000),
        'keep_tokens' => (int) env('IN_WORLD_KEEP_TOKENS', 20000),
        'chars_per_token' => (float) env('IN_WORLD_CHARS_PER_TOKEN', 4),
        'summary_timeout' => (int) env('IN_WORLD_SUMMARY_TIMEOUT', 180),

        // A connector that asks for delivery "push" gets its message answered on the queue, with no limit on the
        // turn (see RunInWorldTurn): only each model step ('step_timeout') and each tool keep their own, and the
        // turn stops at 'timeout' at the latest. Its worker must allow 'timeout' (`queue:work <connection>
        // --queue=in-world --timeout=3600`), on a connection whose retry_after is longer still, and run on
        // several processes, so a long turn never makes another avatar wait. A conversation whose turn gave
        // no sign of life for 'stale_after' seconds is free again; lines the connector did not take are tried
        // again for 'delivery_minutes'. One avatar runs at most 'per_avatar' turns at once (its conversations),
        // which must stay under the number of worker processes, so one is always left for someone else.
        'queued' => [
            'connection' => env('IN_WORLD_QUEUE_CONNECTION'),
            'queue' => env('IN_WORLD_QUEUE', 'in-world'),
            'timeout' => (int) env('IN_WORLD_QUEUED_TIMEOUT', 3600),
            'step_timeout' => (int) env('IN_WORLD_STEP_TIMEOUT', 120),
            'max_steps' => (int) env('IN_WORLD_QUEUED_MAX_STEPS', 150),
            'stale_after' => (int) env('IN_WORLD_STALE_AFTER', 600),
            'delivery_minutes' => (int) env('IN_WORLD_DELIVERY_MINUTES', 10),
            'per_avatar' => (int) env('IN_WORLD_PER_AVATAR', 2),
            // A turn whose process holds more memory than this (MB, resident) stops cleanly before its next
            // request; the next turn of its conversation goes on from where it stopped. A long turn with photos
            // reaches about 150 (90 steps, 19 photos). The worker gives memory back only when it restarts:
            // run it with --max-jobs=1.
            'memory_mb' => (int) env('IN_WORLD_MEMORY_MB', 180),
            // The connector's mark before a text sent without the model, as the agent's thread notes it.
            'system_mark' => env('IN_WORLD_SYSTEM_MARK', '[auto]'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Talk
    |--------------------------------------------------------------------------
    |
    | A Talk turn runs on the queue: each model call may take 'model_timeout' seconds (laravel/ai
    | stops at 60 by default, too short for a long answer), under the job's own limit (280 s).
    |
    */

    'talk' => [
        'model_timeout' => (int) env('TALK_MODEL_TIMEOUT', 180),
    ],

    // An assistant with web search on searches through its provider, at most this many times a turn, or
    // through this MCP server (no key needed) when the provider has no search of its own.
    'web_search' => [
        'url' => env('WEB_SEARCH_URL', 'https://agent.tinyfish.ai/mcp'),
        'max_per_turn' => (int) env('WEB_SEARCH_MAX_PER_TURN', 5),
    ],

    /*
    |--------------------------------------------------------------------------
    | Tool search
    |--------------------------------------------------------------------------
    |
    | Past 'threshold' avatar and external server tools in a turn (0: never), only the connector's tools for
    | everyone and the 'loaded' ones are sent whole; the others wait behind the provider's tool search
    | (Anthropic, OpenAI), found when needed. Providers without one get every tool.
    |
    */

    'tool_search' => [
        'threshold' => (int) env('TOOL_SEARCH_THRESHOLD', 80),
        'loaded' => array_filter(explode(',', (string) env('TOOL_SEARCH_LOADED',
            'eyes_look,look_at,walk_to,route_walk,fly_to,teleport_to,sit_on_prim,stand,prim_list_nearby,prim_find_by_name,prim_touch,prim_touch_by_name,list_script_dialogs,script_dialog_choice,inventory_list,appearance_list_worn,appearance_wear_outfit'))),
    ],

    /*
    |--------------------------------------------------------------------------
    | Repeated tool calls
    |--------------------------------------------------------------------------
    |
    | The same tool call again, with a result already seen: after 'notice' of them in a row the model is told to
    | move on, after 'stop' it must answer without tools (0: never). A call whose result changes does not count.
    |
    */

    'repeats' => [
        'notice' => (int) env('REPEATS_NOTICE', 2),
        'stop' => (int) env('REPEATS_STOP', 5),
    ],

    /*
    |--------------------------------------------------------------------------
    | Background tasks
    |--------------------------------------------------------------------------
    |
    | An assistant with a "Background task" model row may hand long jobs to a task (see StartTask). Tasks
    | run on 'queue' of 'connection' (null: the default one), whose worker must allow 'timeout' seconds:
    | `queue:work --queue=tasks --timeout=3600`, on a connection whose retry_after is longer still.
    |
    */

    'tasks' => [
        'connection' => env('TASKS_QUEUE_CONNECTION'),
        'queue' => env('TASKS_QUEUE', 'tasks'),
        'timeout' => (int) env('TASKS_TIMEOUT', 3600),
        'max_steps' => (int) env('TASKS_MAX_STEPS', 150),
        'model_timeout' => (int) env('TASKS_MODEL_TIMEOUT', 180),
        // A task whose process holds more than this (MB, resident) stops cleanly, as failed; run its worker
        // with --max-jobs=1, which gives the memory back after each task.
        'memory_mb' => (int) env('TASKS_MEMORY_MB', 180),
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
    | A viewer may also announce itself through its avatar's connector token: its addresses must be on one
    | of 'hosts', and it is shown while its last announcement is newer than 'announce_ttl' seconds.
    |
    */

    'eyes' => [
        'url' => env('EYES_URL', 'http://127.0.0.1:9195'),
        'token_file' => env('EYES_TOKEN_FILE'),
        'path' => env('EYES_PATH', '/eyes'),
        'hosts' => array_filter(explode(',', (string) env('EYES_HOSTS', '127.0.0.1'))),
        'announce_ttl' => (int) env('EYES_ANNOUNCE_TTL', 600),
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
    | Common folders (comma separated, at the root of every assistant's account)
    | are shared by all assistants and writable by each, besides its own folder.
    |
    */

    'files' => [
        'driver' => 'webdav',
        'url' => env('NEXTCLOUD_URL'),
        'common' => array_values(array_filter(array_map('trim', explode(',', (string) env('ASSISTANT_COMMON_FOLDERS', ''))))),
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
