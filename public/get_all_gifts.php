<?php
/**
 * GET GIFTS API
 * Endpoint: get_all_gifts.php
 *
 * Query:
 *   limit, offset, page, category, coin_type, is_active
 *   id / gift_id              → exact gift row (empty list if not found)
 *   fields=lite|light|minimal  OR  lite=1  → id/name/price/thumb/category/coin_type
 *   updated_since / since     → only gifts with updated_at >
 *   nocache=1                 → skip API cache
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    exit(0);
}

include 'config.php';
require_once __DIR__ . '/gift_category_helpers.php';
require_once __DIR__ . '/api_cache_helper.php';

header('Cache-Control: private, max-age=30');

$input = array_merge($_GET, $_POST);
$noCache = isset($input['nocache']) && ($input['nocache'] === '1' || $input['nocache'] === 'true');
$lite = gift_request_wants_lite($input);
$updatedSince = gift_parse_updated_since($input);
$giftId = 0;
if (isset($input['id']) && $input['id'] !== '' && $input['id'] !== null) {
    $giftId = (int) $input['id'];
} elseif (isset($input['gift_id']) && $input['gift_id'] !== '' && $input['gift_id'] !== null) {
    $giftId = (int) $input['gift_id'];
}
$limit = isset($input['limit']) ? (int) $input['limit'] : 50;
$offset = isset($input['offset']) ? (int) $input['offset'] : 0;
$page = isset($input['page']) ? (int) $input['page'] : 1;
$limit = max(1, min(200, $limit));
$offset = max(0, $offset);
if (isset($input['page']) && !isset($input['offset'])) {
    $offset = max(0, ($page - 1) * $limit);
}

// Never serve a stale full catalog for lite / delta / pagination / by-id queries.
if ($lite || $updatedSince !== null || $giftId > 0 || isset($input['limit']) || isset($input['offset']) || isset($input['page'])) {
    $noCache = true;
}

$cacheKey = api_cache_key('all_gifts_v3', [
    'host' => $_SERVER['HTTP_HOST'] ?? '',
    'lite' => $lite ? 1 : 0,
    'since' => $updatedSince ?? '',
    'id' => $giftId,
    'limit' => $limit,
    'offset' => $offset,
    'category' => $input['category'] ?? 'all',
    'coin_type' => $input['coin_type'] ?? 'all',
    'is_active' => $input['is_active'] ?? 1,
]);
if (!$noCache) {
    $cached = api_cache_get($cacheKey);
    if ($cached !== null) {
        echo json_encode($cached, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

$response = [];

try {
    if (!$conn) {
        throw new Exception('Database connection failed');
    }

    $excluded = gift_excluded_categories($conn instanceof mysqli ? $conn : null);

    $whereConditions = ['is_active = 1'];
    $params = [];
    $paramTypes = '';

    foreach ($excluded as $ex) {
        $whereConditions[] = 'category != ?';
        $params[] = $ex;
        $paramTypes .= 's';
    }

    if (!empty($input['category']) && $input['category'] != 'all') {
        $whereConditions[] = 'category = ?';
        $params[] = $input['category'];
        $paramTypes .= 's';
    }

    if (!empty($input['coin_type']) && $input['coin_type'] != 'all') {
        $whereConditions[] = 'coin_type = ?';
        $params[] = $input['coin_type'];
        $paramTypes .= 's';
    }

    if (isset($input['is_active']) && $input['is_active'] != '-1') {
        $whereConditions[0] = 'is_active = ?';
        array_unshift($params, (int) $input['is_active']);
        $paramTypes = 'i' . $paramTypes;
    }

    if ($updatedSince !== null) {
        $whereConditions[] = 'updated_at > ?';
        $params[] = $updatedSince;
        $paramTypes .= 's';
    }

    if ($giftId > 0) {
        $whereConditions[] = 'id = ?';
        $params[] = $giftId;
        $paramTypes .= 'i';
    }

    $whereClause = 'WHERE ' . implode(' AND ', $whereConditions);

    $countQuery = "SELECT COUNT(*) as total FROM gifts $whereClause";
    $countStmt = $conn->prepare($countQuery);
    if (!$countStmt) {
        throw new Exception('Count prepare failed: ' . $conn->error);
    }
    if ($paramTypes !== '') {
        $countStmt->bind_param($paramTypes, ...$params);
    }
    $countStmt->execute();
    $totalGifts = (int) ($countStmt->get_result()->fetch_assoc()['total'] ?? 0);
    $countStmt->close();

    $sql = "SELECT
                id,
                gift_name,
                gift_price,
                coin_type,
                category,
                description,
                gift_image,
                gift_video,
                gift_svg,
                gift_file,
                file_type,
                is_active,
                is_global,
                created_at,
                updated_at
            FROM gifts
            $whereClause
            ORDER BY created_at DESC
            LIMIT ? OFFSET ?";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new Exception('Query prepare failed: ' . $conn->error);
    }

    $bindParams = $params;
    $bindTypes = $paramTypes . 'ii';
    $bindParams[] = $limit;
    $bindParams[] = $offset;
    $stmt->bind_param($bindTypes, ...$bindParams);

    $stmt->execute();
    $result = $stmt->get_result();

    $baseUrl = gift_media_base_url();
    $gifts = [];
    while ($gift = $result->fetch_assoc()) {
        if ($lite) {
            $gifts[] = format_gift_row_lite($gift, $baseUrl);
        } else {
            $formatted = format_gift_row($gift, $baseUrl);
            $formatted['id'] = (int) ($formatted['id'] ?? 0);
            $formatted['is_active'] = (bool) ($formatted['is_active'] ?? false);
            $gifts[] = $formatted;
        }
    }
    $stmt->close();

    $current_page = (int) floor($offset / max(1, $limit)) + 1;
    $total_pages = (int) ceil($totalGifts / max(1, $limit));

    $response = [
        'status' => 'success',
        'message' => 'Gifts retrieved successfully',
        'data' => [
            'total_gifts' => $totalGifts,
            'returned_gifts' => count($gifts),
            'limit' => $limit,
            'offset' => $offset,
            'current_page' => $current_page,
            'total_pages' => $total_pages,
            'fields' => $lite ? 'lite' : 'full',
            'updated_since' => $updatedSince,
            'filters' => [
                'id' => $giftId > 0 ? $giftId : null,
                'category' => $input['category'] ?? 'all',
                'coin_type' => $input['coin_type'] ?? 'all',
                'is_active' => $input['is_active'] ?? 1,
            ],
            'gifts' => $gifts,
        ],
    ];
} catch (Exception $e) {
    $response = [
        'status' => 'error',
        'message' => $e->getMessage(),
        'data' => null,
    ];
}

if (!empty($response['status']) && $response['status'] === 'success' && !$noCache) {
    api_cache_set($cacheKey, $response, 90);
}
echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
exit();
