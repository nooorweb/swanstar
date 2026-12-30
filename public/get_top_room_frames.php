<?php
/**
 * Public read: Home All-list top 1/2/3 room card frames.
 * GET, no query params, no auth. Empty frames[] means every rank uses the app default.
 */
define('SKIP_SESSION', true);

include 'config.php';
require_once __DIR__ . '/top_room_frames_helper.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

if (!isset($conn) || !($conn instanceof mysqli)) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Database connection failed'], JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    $rows = top_room_frames_fetch_rows($conn);
} catch (Throwable $e) {
    $rows = null;
}
if ($rows === null) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Could not load top room frames'], JSON_UNESCAPED_SLASHES);
    exit;
}

http_response_code(200);
echo json_encode(top_room_frames_build_payload($rows), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
