<?php

function gift_valid_categories(): array
{
    return ['normal', 'lucky', 'tiktok', 'special', 'vip', 'country', 'unique', 'event', 'cp'];
}

/**
 * Categories excluded from the public gift-getting API.
 * When Lucky Gift is disabled, hide `lucky` from panels (spins blocked separately).
 */
function gift_excluded_categories(?mysqli $conn = null): array
{
    require_once __DIR__ . '/lucky_gift_helpers.php';
    if (!lucky_gift_is_enabled($conn)) {
        return ['lucky'];
    }
    return [];
}

/**
 * Normalized list of categories that should be publicly listed
 * (valid categories minus the excluded ones).
 */
function gift_public_categories(): array
{
    return array_values(array_diff(gift_valid_categories(), gift_excluded_categories()));
}

function normalize_gift_category(string $category): string
{
    $category = strtolower(trim($category));
    $aliases = [
        'general' => 'normal',
        'national' => 'country',
        'activity' => 'special',
        'exclusive' => 'unique',
        'agency' => 'special',
    ];

    $category = $aliases[$category] ?? $category;

    return in_array($category, gift_valid_categories(), true) ? $category : '';
}

function gift_category_label(string $type): string
{
    $labels = [
        'normal' => 'Normal Gifts',
        'lucky' => 'Lucky Gifts',
        'tiktok' => 'TikTok Gifts',
        'special' => 'Special Gifts',
        'vip' => 'VIP Gifts',
        'country' => 'Country Gifts',
        'unique' => 'Unique Gifts',
        'event' => 'Event Gifts',
        'cp' => 'CP Gifts',
    ];

    return $labels[$type] ?? ucfirst($type) . ' Gifts';
}

/**
 * Ensure gift_categories catalog rows exist for all public gift types (incl. cp).
 */
function gift_ensure_category_catalog(mysqli $conn): void
{
    $tableCheck = $conn->query("SHOW TABLES LIKE 'gift_categories'");
    if (!$tableCheck || $tableCheck->num_rows === 0) {
        return;
    }

    $existing = [];
    $res = $conn->query('SELECT type FROM gift_categories');
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $existing[(string) ($row['type'] ?? '')] = true;
        }
        $res->free();
    }

    $maxOrder = 0;
    $orderRes = $conn->query('SELECT COALESCE(MAX(display_order), 0) AS m FROM gift_categories');
    if ($orderRes) {
        $maxOrder = (int) ($orderRes->fetch_assoc()['m'] ?? 0);
        $orderRes->free();
    }

    $stmt = $conn->prepare("
        INSERT INTO gift_categories (name, type, display_order, status)
        VALUES (?, ?, ?, 'active')
    ");
    if (!$stmt) {
        return;
    }

    foreach (gift_public_categories() as $type) {
        if (isset($existing[$type])) {
            continue;
        }
        $maxOrder++;
        $name = gift_category_label($type);
        $stmt->bind_param('ssi', $name, $type, $maxOrder);
        $stmt->execute();
        $existing[$type] = true;
    }
    $stmt->close();
}

function gift_media_base_url(): string
{
    if (!function_exists('mobile_media_base_url')) {
        require_once __DIR__ . '/mobile_api_compat_helper.php';
    }

    return mobile_media_base_url();
}

function format_gift_row(array $gift, string $baseUrl): array
{
    foreach (['gift_image', 'gift_video', 'gift_svg', 'gift_file'] as $field) {
        $urlField = $field . '_url';
        $path = $gift[$field] ?? '';
        if ($path !== '' && strpos($path, 'http') !== 0) {
            $absolute = rtrim($baseUrl, '/') . '/' . ltrim($path, '/');
            $gift[$urlField] = $absolute;
            $gift[$field] = $absolute;
        } else {
            $gift[$urlField] = $path !== '' ? $path : null;
            if ($path !== '') {
                $gift[$field] = $path;
            }
        }
    }
    $gift['is_global'] = (int) ($gift['is_global'] ?? 0);

    return $gift;
}

/**
 * Catalog list row: id, name, price, thumb, category, coin_type.
 * Omits heavy FX fields (gift_video / gift_svg / gift_file / etc.).
 * Use fields=lite|light|minimal or lite=1 on get_all_gifts / gifts WS.
 */
function format_gift_row_lite(array $gift, string $baseUrl): array
{
    $path = (string) ($gift['gift_image'] ?? '');
    if ($path !== '' && strpos($path, 'http') !== 0) {
        $thumb = rtrim($baseUrl, '/') . '/' . ltrim($path, '/');
    } else {
        $thumb = $path !== '' ? $path : null;
    }
    $name = (string) ($gift['gift_name'] ?? '');
    $price = $gift['gift_price'] ?? '0.00';

    return [
        'id' => (int) ($gift['id'] ?? 0),
        'name' => $name,
        'gift_name' => $name,
        'price' => $price,
        'gift_price' => $price,
        'thumb_url' => $thumb,
        'gift_image' => $thumb,
        'category' => (string) ($gift['category'] ?? ''),
        'coin_type' => (string) ($gift['coin_type'] ?? ''),
        'is_global' => (int) ($gift['is_global'] ?? 0),
    ];
}

function gift_request_wants_lite($source = null): bool
{
    if ($source === null) {
        $source = array_merge($_GET, $_POST);
    }
    if (!is_array($source)) {
        return false;
    }
    $fields = strtolower(trim((string) ($source['fields'] ?? '')));
    if (in_array($fields, ['lite', 'light', 'minimal'], true)) {
        return true;
    }
    $lite = $source['lite'] ?? null;
    return $lite === 1 || $lite === '1' || $lite === true || $lite === 'true';
}

function gift_parse_updated_since($source = null): ?string
{
    if ($source === null) {
        $source = array_merge($_GET, $_POST);
    }
    if (!is_array($source)) {
        return null;
    }
    $raw = trim((string) ($source['updated_since'] ?? $source['since'] ?? ''));
    if ($raw === '') {
        return null;
    }
    if (ctype_digit($raw)) {
        $ts = (int) $raw;
        if ($ts > 2000000000) {
            $ts = (int) floor($ts / 1000);
        }
        return date('Y-m-d H:i:s', $ts);
    }
    $parsed = strtotime($raw);
    if ($parsed === false) {
        return null;
    }
    return date('Y-m-d H:i:s', $parsed);
}

function fetch_gifts_for_category(mysqli $conn, string $category, string $baseUrl): array
{
    // Excluded categories (e.g. lucky) are never listed via the gift-getting API.
    if (in_array($category, gift_excluded_categories(), true)) {
        return [];
    }

    $gifts = [];
    $stmt = $conn->prepare("
        SELECT id, gift_name, gift_price, coin_type, category, description,
               gift_image, gift_video, gift_svg, gift_file, file_type, is_active, is_global,
               created_at, updated_at
        FROM gifts
        WHERE category = ? AND is_active = 1
        ORDER BY gift_price ASC, id ASC
    ");
    $stmt->bind_param('s', $category);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $gifts[] = format_gift_row($row, $baseUrl);
    }
    $stmt->close();

    return $gifts;
}

function fetch_all_active_gifts_grouped(mysqli $conn, string $baseUrl): array
{
    $grouped = [];
    foreach (gift_public_categories() as $type) {
        $grouped[$type] = [];
    }

    $excluded = gift_excluded_categories();
    $result = $conn->query("
        SELECT id, gift_name, gift_price, coin_type, category, description,
               gift_image, gift_video, gift_svg, gift_file, file_type, is_active, is_global,
               created_at, updated_at
        FROM gifts
        WHERE is_active = 1
        ORDER BY category ASC, gift_price ASC, id ASC
    ");
    if (!$result) {
        return $grouped;
    }

    while ($row = $result->fetch_assoc()) {
        $category = (string) ($row['category'] ?? '');
        if ($category === '' || in_array($category, $excluded, true)) {
            continue;
        }
        if (!isset($grouped[$category])) {
            $grouped[$category] = [];
        }
        $grouped[$category][] = format_gift_row($row, $baseUrl);
    }

    return $grouped;
}

function build_gift_categories_payload(mysqli $conn): array
{
    gift_ensure_category_catalog($conn);

    $baseUrl = gift_media_base_url();
    $grouped = fetch_all_active_gifts_grouped($conn, $baseUrl);
    $categories = [];
    $seenTypes = [];

    $result = $conn->query("
        SELECT id, name, type, display_order
        FROM gift_categories
        WHERE status = 'active'
        ORDER BY display_order ASC, id ASC
    ");

    if ($result && $result->num_rows > 0) {
        while ($cat = $result->fetch_assoc()) {
            $type = (string) ($cat['type'] ?? '');
            if ($type === '' || in_array($type, gift_excluded_categories(), true)) {
                continue;
            }
            $seenTypes[$type] = true;
            $gifts = $grouped[$type] ?? [];
            $categories[] = [
                'id' => (int) $cat['id'],
                'name' => $cat['name'],
                'type' => $type,
                'display_order' => (int) $cat['display_order'],
                'gift_count' => count($gifts),
                'gifts' => $gifts,
            ];
        }
    }

    $order = count($categories) + 1;
    foreach (gift_public_categories() as $type) {
        if (isset($seenTypes[$type])) {
            continue;
        }
        $gifts = $grouped[$type] ?? [];
        if (count($gifts) === 0) {
            continue;
        }
        $seenTypes[$type] = true;
        $categories[] = [
            'id' => $order,
            'name' => gift_category_label($type),
            'type' => $type,
            'display_order' => $order,
            'gift_count' => count($gifts),
            'gifts' => $gifts,
        ];
        $order++;
    }

    if (count($categories) > 0) {
        return $categories;
    }

    $order = 1;
    foreach (gift_public_categories() as $type) {
        $gifts = $grouped[$type] ?? [];
        if (count($gifts) === 0) {
            continue;
        }
        $categories[] = [
            'id' => $order,
            'name' => gift_category_label($type),
            'type' => $type,
            'display_order' => $order,
            'gift_count' => count($gifts),
            'gifts' => $gifts,
        ];
        $order++;
    }

    return $categories;
}
