<?php
define('SKIP_SESSION', true);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/fcm_config.php';
require_once __DIR__ . '/fcm_send_helper.php';
require_once __DIR__ . '/customer_service_helper.php';

$userId = isset($argv[1]) ? (int) $argv[1] : 80069130;
$scenario = isset($argv[2]) ? (string) $argv[2] : 'new_query'; // new_query, agent_reply, reminder

$creds = get_fcm_credentials();
echo "========================================\n";
echo "Customer Service Push Notification Test\n";
echo "========================================\n";
echo "FCM Service Account Path: " . (defined('FCM_SERVICE_ACCOUNT_PATH') ? FCM_SERVICE_ACCOUNT_PATH : 'undefined') . "\n";
echo "Firebase Project ID: " . ($creds ? $creds['project_id'] : 'NOT LOADED') . "\n";
echo "Service Account Email: " . ($creds ? $creds['client_email'] : 'NOT LOADED') . "\n";
echo "Target User ID: " . $userId . "\n";

$tokens = function_exists('fcm_get_user_tokens') ? fcm_get_user_tokens($conn, $userId) : [];
$tokenFound = !empty($tokens);
echo "FCM Token Found: " . ($tokenFound ? "YES (" . count($tokens) . " token(s))" : "NO") . "\n";
if ($tokenFound) {
    foreach ($tokens as $idx => $t) {
        echo "  [" . ($idx + 1) . "] " . substr($t, 0, 20) . "..." . substr($t, -12) . " (len " . strlen($t) . ")\n";
    }
}

if ($scenario === 'agent_reply') {
    $title = 'Swan Star Customer Service';
    $body = 'You have a new reply from customer support.';
    $data = [
        'type' => 'customer_service',
        'audience' => 'user',
        'query_id' => '123',
    ];
} elseif ($scenario === 'reminder') {
    $title = 'Customer Service Reminder';
    $body = 'A customer service query is still waiting.';
    $data = [
        'type' => 'customer_service_reminder',
        'audience' => 'agent',
        'query_id' => '123',
    ];
} else {
    $title = 'New Customer Service Query';
    $body = 'A user is waiting for support.';
    $data = [
        'type' => 'customer_service',
        'audience' => 'agent',
        'query_id' => '123',
    ];
}

echo "Scenario: " . $scenario . "\n";
echo "Notification Title: " . $title . "\n";
echo "Notification Body: " . $body . "\n";
echo "Data Payload: " . json_encode($data) . "\n";
echo "Dispatching push...\n\n";

$res = customer_service_notify_user($conn, $userId, $title, $body, $data);

echo "========================================\n";
echo "DISPATCH RESULT LOG:\n";
echo "User ID: " . $userId . "\n";
echo "FCM Token Found: " . ($res['token_found'] ? 'YES' : 'NO') . "\n";
echo "Firebase Message ID: " . ($res['firebase_message_id'] ?: 'None') . "\n";
echo "Firebase Error: " . ($res['firebase_error'] ?: 'None (Success)') . "\n";
echo "Success: " . (!empty($res['success']) ? 'YES' : 'NO') . "\n";
echo "========================================\n";

