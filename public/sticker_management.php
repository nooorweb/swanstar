<?php
/**
 * Sticker Management API compatibility endpoint.
 * Main app endpoint: https://swanstarvoice.online/get_stickers.php
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit;
}

include_once __DIR__ . '/config.php';
require_once __DIR__ . '/api_cache_helper.php';

function sticker_api_absolute_url(string $path): string
{
    if ($path === '') {
        return '';
    }

    if (preg_match('/^https?:\/\//i', $path)) {
        return $path;
    }

    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'swanstarvoice.online';
    return $scheme . '://' . $host . '/' . ltrim($path, '/');
}

function sticker_api_respond(array $payload, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function sticker_api_ensure_tables(mysqli $conn): void
{
    include_once __DIR__ . '/sticker_schema.php';
    ensure_sticker_schema($conn);
}

function sticker_api_fetch(mysqli $conn): array
{
    sticker_api_ensure_tables($conn);

    $categories = [];
    $categoryMap = [];

    $categoryResult = $conn->query("
        SELECT id, category_name, file_path, original_filename, mime_type, file_extension, file_size, created_at
        FROM sticker_categories
        WHERE is_active = 1
        ORDER BY id ASC
    ");

    if (!$categoryResult) {
        sticker_api_respond([
            'status' => 'error',
            'message' => 'Failed to fetch sticker categories',
            'error' => $conn->error,
        ], 500);
    }

    while ($row = $categoryResult->fetch_assoc()) {
        $relativePath = (string) ($row['file_path'] ?? '');
        $category = [
            'id' => (int) ($row['id'] ?? 0),
            'category_name' => $row['category_name'] ?? '',
            'file_path' => $relativePath,
            'file_url' => sticker_api_absolute_url($relativePath),
            'original_filename' => $row['original_filename'] ?? '',
            'mime_type' => $row['mime_type'] ?? '',
            'file_extension' => $row['file_extension'] ?? '',
            'file_size' => (int) ($row['file_size'] ?? 0),
            'created_at' => $row['created_at'] ?? '',
            'stickers' => [],
        ];
        $categories[] = $category;
        $categoryMap[$category['id']] = count($categories) - 1;
    }

    $stickerResult = $conn->query("
        SELECT id, category_id, sticker_name, file_path, original_filename, mime_type, file_extension, file_size, created_at
        FROM stickers
        WHERE is_active = 1
        ORDER BY id ASC
    ");

    if (!$stickerResult) {
        sticker_api_respond([
            'status' => 'error',
            'message' => 'Failed to fetch stickers',
            'error' => $conn->error,
        ], 500);
    }

    if ($stickerResult->num_rows === 0) {
        $seederFile = __DIR__ . '/seed_stickers.php';
        if (is_file($seederFile)) {
            require_once $seederFile;
            if (function_exists('seed_stickers')) {
                seed_stickers($conn);
                $stickerResult = $conn->query("
                    SELECT id, category_id, sticker_name, file_path, original_filename, mime_type, file_extension, file_size, created_at
                    FROM stickers
                    WHERE is_active = 1
                    ORDER BY id ASC
                ");
            }
        }
    }

    $stickers = [];
    $uncategorizedIndex = null;

    while ($row = $stickerResult->fetch_assoc()) {
        $relativePath = (string) ($row['file_path'] ?? '');
        $sticker = [
            'id' => (int) ($row['id'] ?? 0),
            'category_id' => (int) ($row['category_id'] ?? 0),
            'sticker_name' => $row['sticker_name'] ?? '',
            'file_path' => $relativePath,
            'file_url' => sticker_api_absolute_url($relativePath),
            'original_filename' => $row['original_filename'] ?? '',
            'mime_type' => $row['mime_type'] ?? '',
            'file_extension' => $row['file_extension'] ?? '',
            'file_size' => (int) ($row['file_size'] ?? 0),
            'created_at' => $row['created_at'] ?? '',
        ];

        $stickers[] = $sticker;
        $categoryId = (int) $sticker['category_id'];

        if (isset($categoryMap[$categoryId])) {
            $categories[$categoryMap[$categoryId]]['stickers'][] = $sticker;
            continue;
        }

        if ($uncategorizedIndex === null) {
            $categories[] = [
                'id' => 0,
                'category_name' => 'Uncategorized',
                'file_path' => '',
                'file_url' => '',
                'original_filename' => '',
                'mime_type' => '',
                'file_extension' => '',
                'file_size' => 0,
                'created_at' => '',
                'stickers' => [],
            ];
            $uncategorizedIndex = count($categories) - 1;
        }

        $categories[$uncategorizedIndex]['stickers'][] = $sticker;
    }

    foreach ($categories as &$categoryRef) {
        $categoryRef['stickers'] = array_values($categoryRef['stickers']);
    }
    unset($categoryRef);
    $categories = array_values($categories);
    $stickers = array_values($stickers);

    $defaultCategoryId = null;
    foreach ($categories as $category) {
        if (!empty($category['stickers'])) {
            $defaultCategoryId = $category['id'];
            break;
        }
    }

    if ($defaultCategoryId === null && !empty($categories)) {
        $defaultCategoryId = $categories[0]['id'];
    }

    return [
        'status' => 'success',
        'message' => 'Sticker categories fetched successfully',
        'categories' => $categories,
        'stickers' => $stickers,
        'default_category_id' => $defaultCategoryId,
    ];
}

$action = strtolower(trim((string) ($_GET['action'] ?? $_POST['action'] ?? 'list')));

if ($action === 'setup') {
    sticker_api_ensure_tables($conn);
    api_cache_stickers_bust();
    sticker_api_respond(['status' => 'success', 'message' => 'Sticker tables are ready']);
}

if ($action === 'seed') {
    require_once __DIR__ . '/seed_stickers.php';
    $seedResult = seed_stickers($conn);
    api_cache_stickers_bust();
    sticker_api_respond($seedResult);
}

if ($action === 'list' || $action === 'admin_list' || $action === 'get_stickers') {
    $cacheKey = api_cache_key('stickers_list', ['v' => 1]);
    $cached = api_cache_get($cacheKey);
    if ($cached !== null) {
        sticker_api_respond($cached);
    }
    $payload = sticker_api_fetch($conn);
    api_cache_set($cacheKey, $payload, 180);
    sticker_api_respond($payload);
}

sticker_api_respond([
    'status' => 'error',
    'message' => 'Unsupported action',
    'actions' => ['setup', 'seed', 'list', 'admin_list', 'get_stickers'],
], 400);
