<?php
require_once __DIR__ . '/config.php';

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET");
header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode([
        "status" => "error",
        "message" => "GET only"
    ]);
    exit;
}

$enabled = false;
$disabled_message = 'Recharge is temporarily unavailable';

$stmt = $conn->prepare("SELECT setting_key, setting_value FROM app_settings WHERE setting_key IN ('play_billing_enabled', 'play_billing_disabled_message')");
if ($stmt) {
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        if ($row['setting_key'] === 'play_billing_enabled') {
            $enabled = (int)$row['setting_value'] === 1 || strtolower($row['setting_value']) === 'true';
        } else if ($row['setting_key'] === 'play_billing_disabled_message') {
            if (trim($row['setting_value']) !== '') {
                $disabled_message = trim($row['setting_value']);
            }
        }
    }
    $stmt->close();
}

if ($enabled) {
    echo json_encode([
        "status" => "success",
        "enabled" => true,
        "message" => "Play Billing is available."
    ]);
} else {
    echo json_encode([
        "status" => "success",
        "enabled" => false,
        "message" => $disabled_message
    ]);
}
