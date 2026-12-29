<?php
header('Content-Type: application/json; charset=utf-8');

include_once __DIR__ . '/config.php';
require_once __DIR__ . '/api_cache_helper.php';

$cacheKey = api_cache_key('stickers_list', ['v' => 1]);
$cached = api_cache_get($cacheKey);
if ($cached !== null) {
    echo json_encode($cached, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

include_once __DIR__ . '/sticker_schema.php';

ensure_sticker_schema($conn);

function sticker_absolute_url(string $path): string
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

if (!sticker_schema_table_exists($conn, 'stickers')) {
    $empty = [
        'status' => 'success',
        'message' => 'No stickers found',
        'categories' => [],
        'stickers' => [],
        'default_category_id' => null,
    ];
    api_cache_set($cacheKey, $empty, 120);
    echo json_encode($empty, JSON_UNESCAPED_UNICODE);
    exit;
}

$categories = [];
$categoryMap = [];

if (sticker_schema_table_exists($conn, 'sticker_categories')) {
    $categorySql = "
        SELECT
            id,
            category_name,
            file_path,
            original_filename,
            mime_type,
            file_extension,
            file_size,
            created_at
        FROM sticker_categories
        WHERE is_active = 1
        ORDER BY id ASC
    ";

    $categoryResult = $conn->query($categorySql);
    if (!$categoryResult) {
        http_response_code(500);
        echo json_encode([
            'status' => 'error',
            'message' => 'Failed to fetch sticker categories',
            'error' => $conn->error,
        ]);
        exit;
    }

    while ($row = $categoryResult->fetch_assoc()) {
        $relativePath = (string) ($row['file_path'] ?? '');
        $category = [
            'id' => (int) ($row['id'] ?? 0),
            'category_name' => $row['category_name'] ?? '',
            'file_path' => $relativePath,
            'file_url' => sticker_absolute_url($relativePath),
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
}

$stickerSql = "
    SELECT
        id,
        category_id,
        sticker_name,
        file_path,
        original_filename,
        mime_type,
        file_extension,
        file_size,
        created_at
    FROM stickers
    WHERE is_active = 1
    ORDER BY id ASC
";

$stickerResult = $conn->query($stickerSql);
if (!$stickerResult) {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Failed to fetch stickers',
        'error' => $conn->error,
    ]);
    exit;
}

if ($stickerResult->num_rows === 0) {
    $seederFile = __DIR__ . '/seed_stickers.php';
    if (is_file($seederFile)) {
        require_once $seederFile;
        if (function_exists('seed_stickers')) {
            seed_stickers($conn);
            $stickerResult = $conn->query($stickerSql);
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
        'file_url' => sticker_absolute_url($relativePath),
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

$payload = [
    'status' => 'success',
    'message' => 'Sticker categories fetched successfully',
    'categories' => $categories,
    'stickers' => $stickers,
    'default_category_id' => $defaultCategoryId,
];

api_cache_set($cacheKey, $payload, 180);

echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
