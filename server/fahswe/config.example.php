<?php
/**
 * Copy to config.local.php and set FAHSWE_API_SECRET.
 * Never commit config.local.php or expose the secret in Flutter/APK.
 */
return [
    'app_id' => getenv('FAHSWE_APP_ID') ?: '<CHANGE_ME>',
    'channel' => getenv('FAHSWE_CHANNEL') ?: '<CHANGE_ME>',
    'api_base' => 'https://game-api.fahswe.com',
    'api_secret' => '',
    'coins_per_minor_unit' => 100,
    'verify_callback_signature' => true,
    'fahswe_enabled' => false,
];
