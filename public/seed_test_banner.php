<?php
/**
 * ONE-TIME seed script: insert a test Rooms Launch Popup banner.
 * 
 * HOW TO USE (on production server):
 *   ssh to server, then run:
 *   php /var/www/swanstar/public/seed_test_banner.php
 *
 * OR run via cURL (protected by token):
 *   curl "https://swanstarvoice.online/seed_test_banner.php?token=seed_sukoon_2026"
 *
 * DELETE THIS FILE after testing is done.
 */

// Simple protection — don't leave this open
$token = $_GET['token'] ?? $_SERVER['argv'][1] ?? '';
if ($token !== 'seed_sukoon_2026') {
    http_response_code(403);
    die(json_encode(['status' => 'error', 'message' => 'Forbidden. Pass ?token=seed_sukoon_2026']));
}

define('SKIP_SESSION', true);
include __DIR__ . '/config.php';
require_once __DIR__ . '/rooms_launch_banner_helpers.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($conn) || !($conn instanceof mysqli)) {
    if (function_exists('ensure_db_connection')) {
        $conn = ensure_db_connection();
    }
}

if (!isset($conn) || $conn->connect_error) {
    http_response_code(500);
    die(json_encode(['status' => 'error', 'message' => 'DB connection failed']));
}

// Ensure table exists
rooms_launch_banner_ensure_schema($conn);

// Check if a banner already exists
$check = $conn->query('SELECT COUNT(*) as cnt FROM rooms_launch_banners WHERE is_active = 1');
$existing = $check ? (int)$check->fetch_assoc()['cnt'] : 0;

if ($existing > 0) {
    echo json_encode([
        'status'  => 'ok',
        'message' => "Already has $existing active banner(s). No insert needed.",
        'action'  => 'skipped',
    ], JSON_PRETTY_PRINT);
    exit;
}

// Insert test banner
$imageUrl    = 'https://swanstarvoice.online/admin/src/assets/banners/rooms_popup_test_banner.jpg';
$redirectUrl = 'https://swanstarvoice.online';
$title       = 'Welcome to Swan Star';
$country     = 'Global';
$sortOrder   = 1;
$isActive    = 1;

$stmt = $conn->prepare(
    'INSERT INTO rooms_launch_banners (title, image_path, redirect_url, country, sort_order, is_active)
     VALUES (?, ?, ?, ?, ?, ?)'
);

if (!$stmt) {
    http_response_code(500);
    die(json_encode(['status' => 'error', 'message' => 'DB prepare failed: ' . $conn->error]));
}

$stmt->bind_param('ssssii', $title, $imageUrl, $redirectUrl, $country, $sortOrder, $isActive);

if ($stmt->execute()) {
    $newId = $conn->insert_id;
    $stmt->close();

    // Bust cache so Flutter app sees it immediately
    rooms_launch_banner_clear_cache();

    echo json_encode([
        'status'  => 'success',
        'message' => 'Test banner inserted successfully!',
        'banner'  => [
            'id'           => $newId,
            'title'        => $title,
            'image_url'    => $imageUrl,
            'redirect_url' => $redirectUrl,
            'country'      => $country,
            'is_active'    => $isActive,
        ],
        'verify_url' => 'https://swanstarvoice.online/get_rooms_launch_banners.php?nocache=1',
        'next_step'  => 'DELETE this seed_test_banner.php file from the server after testing.',
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
} else {
    $stmt->close();
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'DB insert failed: ' . $conn->error]);
}
