<?php
/**
 * Copy to wavegames_config.local.php. Never put jwt_secret in Flutter/APK.
 */
return [
    'enabled' => false,
    'is_test' => false,
    'production_app_key' => '<CHANGE_ME>',
    'testing_app_key' => '<CHANGE_ME>',
    'jwt_secret' => '',
    'jwt_ttl_seconds' => 86400,
    'listing_api' => 'https://my.wavegames.online/admin/game/list',
    'frontend_base' => 'https://wavegames.online',
    'allowlist_game_ids' => ['1', '8', '16', '54', '77', '80', '81'],
    'disabled_game_ids' => [],
    'sheet_height_overrides' => [],
];
