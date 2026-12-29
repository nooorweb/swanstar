<?php
declare(strict_types=1);

/**
 * sud_big_eater_bet.php - Endpoint called on each Big Eater food tap
 * POST https://swanstarvoice.online/sud_big_eater_bet.php
 * Content-Type: application/json
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, Sud-AppId, Sud-Timestamp, Sud-Nonce, Sud-Signature, X-Requested-With');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit(0);
}

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

define('SKIP_SESSION', true);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/sud_game_visibility_helper.php';
require_once __DIR__ . '/sud_big_eater_helper.php';

$rawInput = file_get_contents('php://input');
$input = json_decode($rawInput, true);

if (!is_array($input)) {
    echo json_encode([
        'ret_code' => 1,
        'ret_msg' => 'Invalid JSON input',
    ], JSON_UNESCAPED_UNICODE);
    $conn->close();
    exit;
}

$response = sud_be_process_bet($conn, $input);

echo json_encode($response, JSON_UNESCAPED_UNICODE);
$conn->close();
