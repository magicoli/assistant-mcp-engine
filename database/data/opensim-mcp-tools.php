<?php

/**
 * The tools of the OpenSim connector (opensim-metaverse2mcp) by family, seeded once as McpTool rows of the
 * "opensim" server: the owner edits them afterwards. Social tools go to every assistant. A tool in no family
 * (inventory_empty_trash) is seeded with none and goes to nobody until a role takes it.
 */
return [
    'social' => [
        'agent_find', 'agent_find_by_uuid', 'agent_name_to_uuid', 'avatar_cache_list', 'avatar_classifieds_list',
        'avatar_picks_list', 'avatar_profile_get', 'avatars_nearby', 'bot_task_cancel', 'bot_task_get',
        'bot_task_list_active', 'chat', 'chat_shout', 'chat_whisper', 'directory_search_groups',
        'directory_search_land', 'directory_search_people', 'directory_search_places', 'event_stream_history',
        'event_stream_poll', 'event_stream_stats', 'event_stream_subscribe', 'event_stream_unsubscribe',
        'friend_list', 'friend_map_locate', 'friend_offer_respond', 'friend_offer_send', 'friend_offers_list',
        'friend_rights_get', 'friend_set_rights', 'get_status', 'group_chat_accept_invite', 'group_chat_join',
        'group_chat_leave', 'group_chat_send', 'group_chat_sessions_list', 'group_get_members', 'group_get_profile',
        'group_get_titles', 'group_invite_respond', 'group_list_current', 'group_notices_list', 'group_set_active',
        'group_set_active_title', 'inventory_offer_history_list', 'inventory_offer_policy_rule_add',
        'inventory_offer_policy_rules_clear', 'inventory_offer_policy_rules_list',
        'inventory_offer_policy_rules_load', 'inventory_offer_policy_rules_save', 'is_adult_interaction_allowed',
        'monitor_agent', 'mood_list', 'query_voice', 'room_read', 'send_instant_message', 'set_bot_mood',
        'signals_description', 'signals_nearby', 'speak', 'teleport_offer_respond', 'teleport_offer_send',
        'teleport_offers_list', 'teleport_request_send', 'teleport_requests_list', 'voice', 'voices',
    ],
    'movement' => [
        'active_animations', 'animation_start', 'animation_stop', 'animations_list', 'estate_get_covenant',
        'estate_get_info', 'fly', 'fly_to', 'follow', 'jump', 'landmark_create', 'landmark_list',
        'list_script_animation_permission_requests', 'look_at', 'map', 'move_by', 'parcel_flags_get',
        'parcel_get_by_local_id', 'parcel_get_current', 'region_uuid', 'script_animation_permission_respond',
        'set_home', 'sit', 'sit_on_nearest_sittable_prim', 'sit_on_prim', 'sit_on_prim_by_name', 'stand',
        'start_movement', 'stop_movement', 'teleport_home', 'teleport_to', 'teleport_to_landing_point',
        'teleport_to_landmark', 'teleport_to_region_handle', 'teleport_to_url', 'route_plan', 'route_walk', 'walk_to',
    ],
    'camera' => [
        'eyes_look', 'get_camera_state', 'image_url', 'image_view', 'photo_take', 'set_camera_heading',
        'texture_download',
    ],
    'appearance' => [
        'appearance_attach_item', 'appearance_auto_repair', 'appearance_bake_diagnostics', 'appearance_detach_item',
        'appearance_get_attached_item_transform', 'appearance_get_current_outfit', 'appearance_health_check',
        'appearance_list_attachment_point_mappings', 'appearance_list_worn', 'appearance_rebake',
        'appearance_remove_wearable_item', 'appearance_remove_wearables_by_type', 'appearance_save_current_outfit',
        'appearance_set_attached_item_transform', 'appearance_set_attachment_point_mapping',
        'appearance_visual_param_set', 'appearance_visual_params_list', 'appearance_wear_folder',
        'appearance_wear_outfit', 'appearance_wear_wearable_item', 'attachment_resolve_object',
        'avatar_appearance_list_worn', 'avatar_attachment_touch', 'list_outfits',
    ],
    'profile' => [
        'pick_add', 'pick_delete', 'pick_edit', 'set_about_text', 'set_display_name', 'set_profile_picture',
    ],
    'objects' => [
        'close_object_monitor', 'list_object_monitors', 'list_script_dialogs', 'object_monitor_sim_or_prim',
        'prim_buy', 'prim_children', 'prim_deselect', 'prim_fetch_properties', 'prim_find_by_name', 'prim_inspect',
        'prim_inspect_linkset', 'prim_list_nearby', 'prim_query_objects', 'prim_request_pay_price', 'prim_select',
        'prim_touch', 'prim_touch_by_name', 'script_dialog_choice', 'script_dialog_text_input',
        'task_inventory_list', 'task_inventory_take',
    ],
    'inventory' => [
        'asset_download', 'get_asset_types', 'inventory_copy_item', 'inventory_create_folder',
        'inventory_delete_folder', 'inventory_delete_item', 'inventory_delete_many', 'inventory_give_item',
        'inventory_link_item', 'inventory_list', 'inventory_list_clear', 'inventory_list_retrieve',
        'inventory_move_folder', 'inventory_move_item', 'inventory_move_many', 'inventory_read_text',
        'inventory_rename_folder', 'inventory_rename_item', 'inventory_search',
    ],
    'library' => [
        'library_copy', 'library_list', 'library_search',
    ],
    'build' => [
        'asset_upload_inventory', 'build_apply', 'build_check', 'build_deploy', 'build_inspect', 'build_pack',
        'build_photos', 'build_replace', 'mesh_inspect_gltf', 'mesh_upload_collada', 'mesh_upload_gltf',
        'notecard_copy_inventory_to_task', 'plant_rez', 'prim_apply_uv_preset', 'prim_bulk_adjust_links',
        'prim_clone', 'prim_create', 'prim_delete', 'prim_delete_many', 'prim_link', 'prim_nudge_face_uv',
        'prim_reorder_linkset', 'prim_return_to_owner', 'prim_rez_from_inventory', 'prim_set_build_params',
        'prim_set_description', 'prim_set_everyone_permissions', 'prim_set_face_params', 'prim_set_flexible',
        'prim_set_light', 'prim_set_linkset_root', 'prim_set_name', 'prim_set_next_owner_permissions',
        'prim_set_position', 'prim_set_rotation', 'prim_set_scale', 'prim_set_sculpt', 'prim_set_texture',
        'prim_take', 'prim_tile_uv', 'prim_tile_uv_non_uniform', 'prim_unlink', 'scene_export_gltf',
        'script_content_upload_agent', 'script_content_upload_task', 'script_copy_inventory_to_task',
        'script_get_task_running', 'script_set_task_running', 'script_upload_agent', 'script_upload_task',
        'task_inventory_add', 'task_inventory_remove', 'task_inventory_rename',
    ],
    'land' => [
        'env_get_legacy', 'env_get_parcel', 'env_get_region', 'env_reset_legacy', 'env_reset_region',
        'env_set_legacy_raw', 'env_set_region_raw', 'parcel_accept_given', 'parcel_access_list_get',
        'parcel_permission_diagnostics', 'terrain_heightmap_export_raw', 'terrain_heightmap_import_raw',
        'terrain_heightmap_sample', 'terrain_patch_apply_offset', 'terrain_patch_apply_offset_raw',
        'terrain_patch_cache_verify', 'terrain_patch_diff_raw', 'terrain_terraform',
    ],
    'groups' => [
        'group_ban_list_get', 'group_ban_set', 'group_create', 'group_get_role_members', 'group_get_roles',
        'group_invite_user', 'group_notice_send', 'group_role_add_member', 'group_role_create', 'group_role_delete',
        'group_role_remove_member', 'group_role_update', 'group_update',
    ],
    'estate' => [
        'estate_broadcast_message', 'estate_cancel_restart', 'estate_restart_region', 'estate_restart_schedule_get',
        'estate_restart_schedule_set', 'estate_set_info', 'import_iar_url', 'import_oar_url',
    ],
    'web' => [
        'web_fetch',
    ],
    'diagnostics' => [
        'bot_get', 'bot_list', 'diagnostic_thread_stack_dump', 'diagnostic_thread_stack_dump_blocked',
        'rlv_get_status', 'rlv_list_restrictions', 'rlv_set_im_intake_enabled', 'wallet_get_balance',
    ],
    'owner-powers' => [
        'bot_create', 'bot_delete', 'bot_restart', 'bot_start', 'bot_stop', 'env_reset_parcel',
        'env_set_parcel_raw', 'friend_remove', 'inventory_give_folder', 'parcel_access_list_set',
        'parcel_deed_to_group', 'parcel_eject_user', 'parcel_join', 'parcel_reclaim', 'parcel_set_flags',
        'parcel_set_info', 'parcel_set_landing', 'parcel_subdivide', 'pay', 'prim_set_group_ownership',
        'prim_set_sale_info', 'rlv_process_command', 'rlv_set_runtime_enabled', 'set_partner',
    ],
];
