<?php
/**
 * Room Rankings API (mobile-friendly)
 * GET/POST: room_id, period (all|weekly|today)
 *
 * Example:
 * GET https://swanstarvoice.online/get_room_rankings.php?room_id=6&period=all
 */
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

include __DIR__ . '/config.php';
require_once __DIR__ . '/admin_room_manager_features.php';

$raw = file_get_contents('php://input');
$json = [];
if ($raw !== false && trim($raw) !== '') {
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        $json = $decoded;
    }
}
$data = array_merge($_GET, $_POST, $json);

$room_id = (int) ($data['room_id'] ?? 0);
$period = trim((string) ($data['period'] ?? 'all'));
if (!in_array($period, ['all', 'weekly', 'today'], true)) {
    $period = 'all';
}

if ($room_id <= 0) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'room_id is required']);
    exit;
}

try {
    adminGetRoomRankings($conn, $room_id, $period);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
