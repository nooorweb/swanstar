<?php
/**
 * Copy to config.local.php. Never put app_key in Flutter/APK.
 */
return [
    'app_id' => getenv('HIVEPLAY_APP_ID') ?: '<CHANGE_ME>',
    'app_key' => getenv('HIVEPLAY_APP_KEY') ?: '<CHANGE_ME>',
    'env' => 'prod',
    'api_base' => 'https://api2023.duolepoker.com',
    'enabled' => false,
    'verify_callback_signature' => true,
    'timestamp_max_age' => 300,
    'code_ttl_seconds' => 86400,
    'ss_token_ttl_seconds' => 315360000,
    'orphan_refund_idle_seconds' => 300,
];
