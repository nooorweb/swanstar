<?php
/**
 * Rooms-Tab Launch Popup Banner API
 *
 * GET  https://swanstarvoice.online/get_rooms_launch_banners.php
 * GET  ?user_id=<id>   (optional — resolves user country for targeted banners)
 * GET  ?country=<name> (optional — explicit country override)
 * GET  ?nocache=1      (optional — bypass response cache)
 *
 * No auth token required.
 *
 * Response:
 * {
 *   "status":  "success",
 *   "banners": [ { id, title, image_url, redirect_url, country, sort_order, is_active } ]
 * }
 *
 * "banners": [] means no popup — the app will NOT show sample cards.
 * A non-200 or non-success response keeps temporary sample cards on screen.
 *
 * This endpoint is separate from:
 *   - get_user_banners.php  (Home small carousel)
 *   - get_home_banners.php  (Home splash slider)
 */
define('SKIP_SESSION', true);

include __DIR__ . '/config.php';
require_once __DIR__ . '/banner_redirect_helper.php';
require_once __DIR__ . '/rooms_launch_banner_helpers.php';
require_once __DIR__ . '/api_cache_helper.php';

banner_api_send_cors_headers();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=60');

// ── Input ────────────────────────────────────────────────────────────────────

$jsonInput = json_decode(file_get_contents('php://input'), true);
if (!is_array($jsonInput)) {
    $jsonInput = [];
}

$userId  = $_GET['user_id']  ?? $_POST['user_id']  ?? ($jsonInput['user_id']  ?? '');
$country = $_GET['country']  ?? $_POST['country']  ?? ($jsonInput['country']  ?? '');
$all     = !empty($_GET['all']) || !empty($_GET['include_inactive']) || !empty($_POST['all']) || !empty($_POST['include_inactive']) || !empty($jsonInput['all']);
$nocache = $all || isset($_GET['nocache']) || isset($_POST['nocache']) || !empty($jsonInput['nocache']);

// ── Database connection validation ───────────────────────────────────────────

if (!isset($conn) || !($conn instanceof mysqli)) {
    if (function_exists('ensure_db_connection')) {
        $conn = ensure_db_connection();
    }
}

if (!isset($conn) || !($conn instanceof mysqli) || $conn->connect_error) {
    http_response_code(500);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Database connection unavailable',
    ]);
    exit;
}

// ── Country resolution ───────────────────────────────────────────────────────

require_once __DIR__ . '/country_visibility_helper.php';

// Explicit country param takes priority
$countryFilter = country_visibility_normalize($country);

// Fall back to user's stored country when only user_id is provided
if ($countryFilter === null && $userId !== '' && is_numeric($userId)) {
    $countryFilter = country_visibility_resolve_user_country($conn, $userId);
}

// ── Cache check ───────────────────────────────────────────────────────────────

$cacheKey = api_cache_key('rooms_launch_banners', [
    'host'    => $_SERVER['HTTP_HOST'] ?? '',
    'country' => $countryFilter ?? 'all',
    'user_id' => (string) $userId,
]);

if (!$nocache) {
    $cached = api_cache_get($cacheKey);
    if (is_array($cached)) {
        echo json_encode($cached, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

// ── Fetch from DB ─────────────────────────────────────────────────────────────

$banners = rooms_launch_banner_fetch_rows($conn, $countryFilter, $all, $all, $userId);

// Per spec: always return status=success; "banners": [] = no popup.
$payload = [
    'status'  => 'success',
    'banners' => $banners,
];

// ── Cache and respond ─────────────────────────────────────────────────────────

if (!$nocache) {
    api_cache_set($cacheKey, $payload, 120);
}

echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
