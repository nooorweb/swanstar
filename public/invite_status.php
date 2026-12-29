<?php
/**
 * Mobile flag: is invite / referral feature enabled?
 * Admin → Invite Management kill switch (app_settings.invite_management_enabled).
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/referral_apply_helper.php';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST');
header('Content-Type: application/json; charset=UTF-8');

$enabled = referral_invite_enabled($conn);
$message = $enabled
    ? 'Invite feature is available.'
    : referral_invite_disabled_message($conn);

echo json_encode([
    'status' => 'success',
    'enabled' => $enabled,
    'message' => $message,
    'reward_gold' => (float) REFERRAL_REWARD_GOLD,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
