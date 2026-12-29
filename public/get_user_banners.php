<?php
include 'config.php';
require_once __DIR__ . '/banner_redirect_helper.php';
require_once __DIR__ . '/country_visibility_helper.php';

banner_api_send_cors_headers();
header('Content-Type: application/json; charset=utf-8');

$jsonInput = json_decode(file_get_contents('php://input'), true);
if (!is_array($jsonInput)) {
    $jsonInput = [];
}

$user_id = $_GET['user_id'] ?? $_POST['user_id'] ?? ($jsonInput['user_id'] ?? '');
$country = $_GET['country'] ?? $_POST['country'] ?? ($jsonInput['country'] ?? ($jsonInput['location'] ?? ''));
$location = $_GET['location'] ?? $_POST['location'] ?? ($jsonInput['location'] ?? '');
if ($country === '' && $location !== '') {
    $country = $location;
}

$nocache = isset($_GET['nocache']) || isset($_POST['nocache']) || !empty($jsonInput['nocache']);
$base = banner_app_base_url();

if (!function_exists('api_cache_get')) {
    require_once __DIR__ . '/api_cache_helper.php';
}

$countryFilter = country_visibility_resolve_filter($conn, [
    'country' => $country,
    'user_id' => $user_id,
]);

$cacheKey = api_cache_key('user_banners', [
    'host' => $_SERVER['HTTP_HOST'] ?? '',
    'base' => $base,
    'user_id' => (string) $user_id,
    'country' => $countryFilter ?? 'all',
]);

if (!$nocache) {
    $cached = api_cache_get($cacheKey);
    if (is_array($cached)) {
        echo json_encode($cached, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

banner_ensure_schema($conn);

$banners = [];
if ($countryFilter !== null) {
    $stmt = $conn->prepare('
        SELECT * FROM banners
        WHERE country = ? OR country = \'Global\' OR country IS NULL OR country = \'\'
        ORDER BY id DESC
    ');
    if ($stmt) {
        $stmt->bind_param('s', $countryFilter);
        $stmt->execute();
        $result = $stmt->get_result();
    } else {
        $result = false;
    }
} else {
    $result = $conn->query('SELECT * FROM banners ORDER BY id DESC');
}

if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $row = normalize_banner_row($row, $base, $user_id);
        $row = country_visibility_attach_location($row, 'country');
        $image = trim((string) ($row['image_path'] ?? ''));
        if ($image === '') {
            continue;
        }
        if (isset($row['id'])) {
            $row['id'] = (int) $row['id'];
        }
        $banners[] = $row;
    }
}

if (isset($stmt) && $stmt instanceof mysqli_stmt) {
    $stmt->close();
}

if (count($banners) > 0) {
    $payload = [
        'status' => 'success',
        'message' => 'Banners found',
        'total' => count($banners),
        'banners' => $banners,
    ];
} else {
    $payload = [
        'status' => 'error',
        'message' => 'No banners found.',
    ];
}

if (!$nocache && count($banners) > 0) {
    api_cache_set($cacheKey, $payload, 120);
}

echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
