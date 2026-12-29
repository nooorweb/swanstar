<?php
/**
 * Mobile flag: is daily seat-time reward enabled?
 * NOTE: Hourly coin reward has been disabled per management request.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/daily_seat_activity_helper.php';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST');
header('Content-Type: application/json; charset=UTF-8');

$enabled = daily_seat_enabled($conn) && (daily_seat_reward_coins($conn) > 0);
$message = $enabled
    ? 'Seat time rewards are available.'
    : daily_seat_disabled_message($conn);

echo json_encode([
    'status' => 'success',
    'enabled' => false,
    'message' => $message,
    'seconds_required' => 0,
    'reward_coins' => 0,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
