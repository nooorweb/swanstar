<?php
/**
 * Swan Star landing page APK info + download (swanstarvoice.online).
 * Admin uploads via existing APK Upload page → uploads/apk/ + apk_uploads table.
 */
declare(strict_types=1);

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowedOrigins = [
    'https://www.swanstarvoice.online',
    'http://www.swanstarvoice.online',
    'https://swanstarvoice.online',
    'http://swanstarvoice.online',
    'https://swanstarvoice.online',
    'http://swanstarvoice.online',
    'https://swanstarvoice.online',
    'http://swanstarvoice.online',
    'https://swanstarvoice.online',
    'http://swanstarvoice.online',
    'http://localhost',
];
if ($origin && in_array($origin, $allowedOrigins, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
} else {
    header('Access-Control-Allow-Origin: https://swanstarvoice.online');
}
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$configPath = __DIR__ . '/config.php';
$conn = null;
if (is_file($configPath)) {
    ob_start();
    include $configPath;
    ob_end_clean();
}

$defaultApkName = 'drozly-chat.apk';
$fallbackApkName = 'swanstar.apk';
$uploadDir = __DIR__ . '/uploads/apk/';

function resolve_apk_path(string $uploadDir, string $defaultName, string $fallbackName, ?array $dbRecord): ?string
{
    if ($dbRecord && !empty($dbRecord['file_path'])) {
        $rel = ltrim((string) $dbRecord['file_path'], '/');
        $fromDb = __DIR__ . '/' . $rel;
        if (is_file($fromDb)) {
            return $fromDb;
        }
    }
    foreach ([$defaultName, $fallbackName] as $name) {
        $p = $uploadDir . $name;
        if (is_file($p)) {
            return $p;
        }
    }
    return null;
}

function get_active_record(mysqli $conn): ?array
{
    $sql = 'SELECT * FROM apk_uploads WHERE is_active = 1 ORDER BY created_at DESC LIMIT 1';
    $res = $conn->query($sql);
    if ($res && $res->num_rows > 0) {
        return $res->fetch_assoc();
    }
    return null;
}

$dbRecord = null;
if (isset($conn) && $conn instanceof mysqli) {
    try {
        $dbRecord = get_active_record($conn);
    } catch (Throwable $e) {
        error_log('oniza_landing_apk db: ' . $e->getMessage());
    }
}

$apkPath = resolve_apk_path($uploadDir, $defaultApkName, $fallbackApkName, $dbRecord);
$apkExists = $apkPath !== null && is_file($apkPath);

if (isset($_GET['download']) && $apkExists) {
    $fileSize = filesize($apkPath);
    $downloadName = $dbRecord['file_name'] ?? basename($apkPath);

    if ($dbRecord && isset($conn) && $conn instanceof mysqli) {
        try {
            $stmt = $conn->prepare('UPDATE apk_uploads SET download_count = download_count + 1 WHERE id = ?');
            if ($stmt) {
                $id = (int) $dbRecord['id'];
                $stmt->bind_param('i', $id);
                $stmt->execute();
                $stmt->close();
            }
        } catch (Throwable $e) {
            error_log('oniza_landing_apk count: ' . $e->getMessage());
        }
    }

    header('Content-Type: application/vnd.android.package-archive');
    header('Content-Disposition: attachment; filename="' . basename($downloadName) . '"');
    header('Content-Length: ' . $fileSize);
    header('Cache-Control: no-store, no-cache, must-revalidate');
    readfile($apkPath);
    exit;
}

// JSON info
header('Content-Type: application/json; charset=utf-8');

$downloadCount = 0;
$version = null;
if ($dbRecord) {
    $downloadCount = (int) ($dbRecord['download_count'] ?? 0);
    $version = $dbRecord['version'] ?? null;
}

$fileSize = $apkExists ? filesize($apkPath) : 0;
$baseUrl = 'https://swanstarvoice.online/oniza_landing_apk.php';

echo json_encode([
    'status' => 'success',
    'available' => $apkExists,
    'download_count' => $downloadCount,
    'version' => $version,
    'file_size_bytes' => $fileSize,
    'file_size_mb' => $apkExists ? round($fileSize / (1024 * 1024), 2) : 0,
    'download_url' => $apkExists ? ($baseUrl . '?download=1') : null,
    'app_name' => 'Swan Star',
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
