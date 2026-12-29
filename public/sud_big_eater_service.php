<?php
declare(strict_types=1);

/**
 * sud_big_eater_service.php - Game service lifecycle manager for Big Eater
 * Supports CLI and HTTP actions:
 *  - create: push game_create event to SUD and save returned mode_id
 *  - delete: push delete-game event to SUD and stop service
 *  - change_chips: delete first, then create with new chip amounts
 *  - status: return current mode_id and chip configurations
 */

define('SKIP_SESSION', true);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/sud_game_visibility_helper.php';
require_once __DIR__ . '/sud_big_eater_helper.php';

$isCli = (php_sapi_name() === 'cli');

if (!$isCli) {
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        http_response_code(204);
        exit(0);
    }
}

$action = '';
$chips = null;
$roomId = '0';
$modeId = null;

if ($isCli) {
    $action = $argv[1] ?? 'status';
    if (isset($argv[2])) {
        if ($action === 'create' || $action === 'change_chips') {
            $parsed = json_decode($argv[2], true);
            if (is_array($parsed)) {
                $chips = $parsed;
            } elseif (strpos($argv[2], ',') !== false) {
                $chips = array_map('intval', explode(',', $argv[2]));
            }
        } elseif ($action === 'delete') {
            $modeId = $argv[2];
        }
    }
    if (isset($argv[3])) {
        $roomId = $argv[3];
    }
} else {
    $action = $_GET['action'] ?? $_POST['action'] ?? '';
    $rawInput = file_get_contents('php://input');
    $body = json_decode($rawInput, true);
    if (is_array($body)) {
        $action = $body['action'] ?? $action;
        $chips = $body['chips'] ?? $chips;
        $roomId = $body['room_id'] ?? $roomId;
        $modeId = $body['mode_id'] ?? $modeId;
    }
    if ($action === '') {
        $action = 'status';
    }
}

$response = [];

switch ($action) {
    case 'create':
    case 'game_create':
        $response = sud_be_game_create($conn, $chips, $roomId);
        break;

    case 'delete':
    case 'delete-game':
    case 'delete_game':
        $response = sud_be_game_delete($conn, $modeId, $roomId);
        break;

    case 'change_chips':
    case 'update_chips':
        if (!is_array($chips) || empty($chips)) {
            $chips = [100, 500, 1000, 5000];
        }
        $response = sud_be_change_chips($conn, $chips, $roomId);
        break;

    case 'status':
    default:
        $response = sud_be_get_service_status($conn);
        break;
}

if ($isCli) {
    echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
} else {
    echo json_encode($response, JSON_UNESCAPED_UNICODE);
}

$conn->close();
