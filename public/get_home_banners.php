<?php
/**
 * Mobile Home Screen Banner Slider API (Sukoon / all apps)
 *
 * GET/POST: get_home_banners.php
 * Optional: country=Pakistan  (returns Global + that country)
 * Optional: nocache=1
 *
 * Response: banners[] with image_url for slider + optional redirect_url on tap
 */
define('SKIP_SESSION', true);

include 'config.php';
require_once __DIR__ . '/banner_redirect_helper.php';
require_once __DIR__ . '/home_banner_helpers.php';
require_once __DIR__ . '/api_cache_helper.php';

banner_api_send_cors_headers();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=60');

$jsonInput = json_decode(file_get_contents('php://input'), true);
if (!is_array($jsonInput)) {
    $jsonInput = [];
}

$country = $_GET['country'] ?? $_POST['country'] ?? ($jsonInput['country'] ?? '');
$userId = $_GET['user_id'] ?? $_POST['user_id'] ?? ($jsonInput['user_id'] ?? '');
$nocache = isset($_GET['nocache']) || isset($_POST['nocache']) || !empty($jsonInput['nocache']);

$countryFilter = home_banner_normalize_country_filter($country);

// If only user_id sent, try resolve user country for targeted banners
if ($countryFilter === null && $userId !== '' && is_numeric($userId)) {
    $uid = (int) $userId;
    $stmt = $conn->prepare('SELECT country FROM users WHERE id = ? OR unique_user_id = ? LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('ii', $uid, $uid);
        $stmt->execute();
        $urow = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!empty($urow['country'])) {
            $countryFilter = home_banner_normalize_country_filter((string) $urow['country']);
        }
    }
}

$cacheKey = api_cache_key('home_banners', [
    'host' => $_SERVER['HTTP_HOST'] ?? '',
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

$banners = home_banner_fetch_rows($conn, $countryFilter, $userId);
$payload = home_banner_build_payload(
    $banners,
    count($banners) > 0 ? 'Home banners loaded' : 'No home banners yet'
);

if (!$nocache) {
    api_cache_set($cacheKey, $payload, 120);
}

echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
