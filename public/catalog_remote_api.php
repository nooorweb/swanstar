<?php
/**
 * Receives super-catalog writes for this app only.
 * Token must match MAC_REMOTE_TOKEN in multi_app_catalog_config.php.
 */
declare(strict_types=1);

define('SKIP_SESSION', true);
const CATALOG_REMOTE_TOKEN = 'fa8779bb98a8c155ce34a2c1d40a73313c33d125f003fd13be975fb42e35d740';

function catalog_remote_out(int $code, array $body): void
{
    if (!headers_sent()) {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode($body);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    catalog_remote_out(405, ['ok' => false, 'message' => 'POST only']);
}

$req = $_POST;
$contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? '');
if (stripos($contentType, 'application/json') !== false) {
    $decoded = json_decode((string) file_get_contents('php://input'), true);
    if (is_array($decoded)) {
        $req = $decoded;
    }
}

$token = (string) ($req['token'] ?? ($_SERVER['HTTP_X_CATALOG_TOKEN'] ?? ''));
if ($token === '' || !hash_equals(CATALOG_REMOTE_TOKEN, $token)) {
    catalog_remote_out(403, ['ok' => false, 'message' => 'Forbidden']);
}

$action = trim((string) ($req['action'] ?? ''));
if ($action === 'ping') {
    catalog_remote_out(200, ['ok' => true, 'pong' => true]);
}

require_once __DIR__ . '/config.php';
if (!isset($conn) || !($conn instanceof mysqli)) {
    catalog_remote_out(500, ['ok' => false, 'message' => 'Database unavailable']);
}

$giftHelper = __DIR__ . '/gift_category_helpers.php';
if (is_file($giftHelper)) {
    require_once $giftHelper;
}

function catalog_remote_category(string $category): string
{
    $category = strtolower(trim($category));
    if ($category === '') {
        return 'normal';
    }
    if (function_exists('normalize_gift_category')) {
        $normalized = normalize_gift_category($category);
        if ($normalized !== '') {
            return $normalized;
        }
    }
    return $category;
}

function catalog_remote_has_column(mysqli $conn, string $table, string $column): bool
{
    $table = preg_replace('/[^a-z_]/', '', $table);
    $column = preg_replace('/[^a-z_]/', '', $column);
    $res = @$conn->query("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
    return $res && $res->num_rows > 0;
}

function catalog_remote_safe_relative(string $relative): ?string
{
    $relative = ltrim(str_replace('\\', '/', $relative), '/');
    if ($relative === '' || str_contains($relative, '..') || str_contains($relative, "\0")) {
        return null;
    }
    $allowed = str_starts_with($relative, 'uploads/gifts/')
        || str_starts_with($relative, 'uploads/mall/')
        || str_starts_with($relative, 'uploads/payment_wallet/');
    if (!$allowed || !preg_match('#^[a-zA-Z0-9_./-]+$#', $relative)) {
        return null;
    }
    return $relative;
}

function catalog_remote_upsert_gift(mysqli $conn, array $gift): array
{
    $name = trim((string) ($gift['gift_name'] ?? ''));
    if ($name === '') {
        return ['ok' => false, 'message' => 'empty gift_name'];
    }
    $fields = [
        'gift_price' => (float) ($gift['gift_price'] ?? 0),
        'coin_type' => in_array($gift['coin_type'] ?? '', ['gold', 'diamond'], true) ? $gift['coin_type'] : 'gold',
        'category' => catalog_remote_category((string) ($gift['category'] ?? 'normal')),
        'description' => (string) ($gift['description'] ?? ''),
        'gift_image' => (string) ($gift['gift_image'] ?? ''),
        'gift_video' => (string) ($gift['gift_video'] ?? ''),
        'gift_svg' => (string) ($gift['gift_svg'] ?? ''),
        'gift_file' => (string) ($gift['gift_file'] ?? ''),
        'file_type' => (string) ($gift['file_type'] ?? ''),
        'is_active' => (int) ($gift['is_active'] ?? 1),
    ];
    $hasFileType = catalog_remote_has_column($conn, 'gifts', 'file_type');
    $check = $conn->prepare('SELECT id FROM gifts WHERE gift_name = ? LIMIT 1');
    if (!$check) {
        return ['ok' => false, 'message' => 'gift lookup failed'];
    }
    $check->bind_param('s', $name);
    $check->execute();
    $existing = $check->get_result()->fetch_assoc();
    $check->close();

    if ($existing) {
        $id = (int) $existing['id'];
        if ($hasFileType) {
            $stmt = $conn->prepare('UPDATE gifts SET gift_price=?, coin_type=?, category=?, description=?, gift_image=?, gift_video=?, gift_svg=?, gift_file=?, file_type=?, is_active=?, updated_at=NOW() WHERE id=?');
            $stmt->bind_param('dssssssssii', $fields['gift_price'], $fields['coin_type'], $fields['category'], $fields['description'], $fields['gift_image'], $fields['gift_video'], $fields['gift_svg'], $fields['gift_file'], $fields['file_type'], $fields['is_active'], $id);
        } else {
            $stmt = $conn->prepare('UPDATE gifts SET gift_price=?, coin_type=?, category=?, description=?, gift_image=?, gift_video=?, gift_svg=?, gift_file=?, is_active=?, updated_at=NOW() WHERE id=?');
            $stmt->bind_param('dssssssii', $fields['gift_price'], $fields['coin_type'], $fields['category'], $fields['description'], $fields['gift_image'], $fields['gift_video'], $fields['gift_svg'], $fields['gift_file'], $fields['is_active'], $id);
        }
        if (!$stmt || !$stmt->execute()) {
            return ['ok' => false, 'message' => 'gift update failed'];
        }
        $stmt->close();
        return ['ok' => true, 'action' => 'updated', 'id' => $id, 'gift_name' => $name];
    }

    if ($hasFileType) {
        $stmt = $conn->prepare('INSERT INTO gifts (gift_name, gift_price, coin_type, category, description, gift_image, gift_video, gift_svg, gift_file, file_type, is_active, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,NOW())');
        $stmt->bind_param('sdssssssssi', $name, $fields['gift_price'], $fields['coin_type'], $fields['category'], $fields['description'], $fields['gift_image'], $fields['gift_video'], $fields['gift_svg'], $fields['gift_file'], $fields['file_type'], $fields['is_active']);
    } else {
        $stmt = $conn->prepare('INSERT INTO gifts (gift_name, gift_price, coin_type, category, description, gift_image, gift_video, gift_svg, gift_file, is_active, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,NOW())');
        $stmt->bind_param('sdssssssi', $name, $fields['gift_price'], $fields['coin_type'], $fields['category'], $fields['description'], $fields['gift_image'], $fields['gift_video'], $fields['gift_svg'], $fields['gift_file'], $fields['is_active']);
    }
    if (!$stmt || !$stmt->execute()) {
        return ['ok' => false, 'message' => 'gift insert failed'];
    }
    $newId = (int) $stmt->insert_id;
    $stmt->close();
    return ['ok' => true, 'action' => 'inserted', 'id' => $newId, 'gift_name' => $name];
}

function catalog_remote_upsert_mall(mysqli $conn, array $item): array
{
    $itemName = trim((string) ($item['item_name'] ?? $item['name'] ?? ''));
    $category = trim((string) ($item['category'] ?? ''));
    if ($itemName === '' || $category === '') {
        return ['ok' => false, 'message' => 'empty item_name or category'];
    }
    $price7 = (string) ($item['price_7_days'] ?? '0');
    $price30 = (string) ($item['price_30_days'] ?? '0');
    $image = (string) ($item['image_url'] ?? '');
    $svga = (string) ($item['svga_url'] ?? '');
    $desc = (string) ($item['description'] ?? '');
    $status = (string) ($item['status'] ?? 'active');
    $hasName = catalog_remote_has_column($conn, 'mall_items', 'name');

    $check = $conn->prepare('SELECT id FROM mall_items WHERE item_name = ? AND category = ? LIMIT 1');
    if (!$check) {
        return ['ok' => false, 'message' => 'mall lookup failed'];
    }
    $check->bind_param('ss', $itemName, $category);
    $check->execute();
    $existing = $check->get_result()->fetch_assoc();
    $check->close();

    if ($existing) {
        $id = (int) $existing['id'];
        if ($hasName) {
            $stmt = $conn->prepare('UPDATE mall_items SET name=?, price_7_days=?, price_30_days=?, image_url=?, svga_url=?, description=?, status=?, updated_at=NOW() WHERE id=?');
            $stmt->bind_param('sssssssi', $itemName, $price7, $price30, $image, $svga, $desc, $status, $id);
        } else {
            $stmt = $conn->prepare('UPDATE mall_items SET price_7_days=?, price_30_days=?, image_url=?, svga_url=?, description=?, status=?, updated_at=NOW() WHERE id=?');
            $stmt->bind_param('ssssssi', $price7, $price30, $image, $svga, $desc, $status, $id);
        }
        if (!$stmt || !$stmt->execute()) {
            return ['ok' => false, 'message' => 'mall update failed'];
        }
        $stmt->close();
        return ['ok' => true, 'action' => 'updated', 'id' => $id, 'item_name' => $itemName];
    }

    if ($hasName) {
        $stmt = $conn->prepare('INSERT INTO mall_items (item_name, name, category, price_7_days, price_30_days, image_url, svga_url, description, status, created_at) VALUES (?,?,?,?,?,?,?,?,?,NOW())');
        $stmt->bind_param('sssssssss', $itemName, $itemName, $category, $price7, $price30, $image, $svga, $desc, $status);
    } else {
        $stmt = $conn->prepare('INSERT INTO mall_items (item_name, category, price_7_days, price_30_days, image_url, svga_url, description, status, created_at) VALUES (?,?,?,?,?,?,?,?,NOW())');
        $stmt->bind_param('ssssssss', $itemName, $category, $price7, $price30, $image, $svga, $desc, $status);
    }
    if (!$stmt || !$stmt->execute()) {
        return ['ok' => false, 'message' => 'mall insert failed'];
    }
    $newId = (int) $stmt->insert_id;
    $stmt->close();
    return ['ok' => true, 'action' => 'inserted', 'id' => $newId, 'item_name' => $itemName];
}

function catalog_remote_upsert_categories(mysqli $conn, array $rows): array
{
    $synced = 0;
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $type = (string) ($row['type'] ?? '');
        $name = (string) ($row['name'] ?? '');
        if ($type === '') {
            continue;
        }
        $order = (int) ($row['display_order'] ?? 0);
        $status = (string) ($row['status'] ?? 'active');
        $chk = $conn->prepare('SELECT id FROM gift_categories WHERE type = ? LIMIT 1');
        if (!$chk) {
            continue;
        }
        $chk->bind_param('s', $type);
        $chk->execute();
        $ex = $chk->get_result()->fetch_assoc();
        $chk->close();
        if ($ex) {
            $id = (int) $ex['id'];
            $u = $conn->prepare('UPDATE gift_categories SET name=?, display_order=?, status=? WHERE id=?');
            if ($u) {
                $u->bind_param('sisi', $name, $order, $status, $id);
                $u->execute();
                $u->close();
            }
        } else {
            $i = $conn->prepare('INSERT INTO gift_categories (name, type, display_order, status) VALUES (?,?,?,?)');
            if ($i) {
                $i->bind_param('ssis', $name, $type, $order, $status);
                $i->execute();
                $i->close();
            }
        }
        $synced++;
    }
    return ['ok' => true, 'synced' => $synced];
}

function catalog_remote_app(): array
{
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    $key = 'kingstar';
    $label = 'Kingstar';
    $domain = 'kingstarvoice.online';
    if (str_contains($host, 'sukoon') || str_contains(__DIR__, 'shaheen')) {
        $key = 'sukoon';
        $label = 'Sukoon Star';
        $domain = 'sukoonstar.online';
    } elseif (str_contains($host, 'foorparty') || str_contains(__DIR__, 'foorparty')) {
        $key = 'foorparty';
        $label = 'Foor Party';
        $domain = 'foorparty.online';
    } elseif (str_contains($host, 'oniza') || str_contains(__DIR__, 'oniza')) {
        $key = 'oniza';
        $label = 'Oniza Voice';
        $domain = 'onizavoice.online';
    } elseif (str_contains($host, 'swanstar') || str_contains(__DIR__, 'swanstar') || str_contains(__DIR__, 'Newapp')) {
        $key = 'swanstar';
        $label = 'Swan Star';
        $domain = 'swanstarvoice.online';
    }
    return [
        'key' => $key,
        'label' => $label,
        'domain' => $domain,
        'public_path' => __DIR__,
    ];
}

try {
    switch ($action) {
        case 'stats':
            $gifts = (int) ($conn->query('SELECT COUNT(*) c FROM gifts')->fetch_assoc()['c'] ?? 0);
            $mall = (int) ($conn->query('SELECT COUNT(*) c FROM mall_items')->fetch_assoc()['c'] ?? 0);
            $cats = 0;
            $cr = @$conn->query('SELECT COUNT(*) c FROM gift_categories');
            if ($cr) {
                $cats = (int) ($cr->fetch_assoc()['c'] ?? 0);
            }
            catalog_remote_out(200, ['ok' => true, 'gifts' => $gifts, 'mall' => $mall, 'categories' => $cats]);
            break;

        case 'upsert_gift':
            $gift = $req['gift'] ?? null;
            if (!is_array($gift)) {
                catalog_remote_out(400, ['ok' => false, 'message' => 'gift payload required']);
            }
            catalog_remote_out(200, catalog_remote_upsert_gift($conn, $gift));
            break;

        case 'upsert_mall':
            $item = $req['item'] ?? null;
            if (!is_array($item)) {
                catalog_remote_out(400, ['ok' => false, 'message' => 'mall payload required']);
            }
            catalog_remote_out(200, catalog_remote_upsert_mall($conn, $item));
            break;

        case 'upsert_categories':
            $rows = $req['rows'] ?? [];
            if (!is_array($rows)) {
                $rows = [];
            }
            catalog_remote_out(200, catalog_remote_upsert_categories($conn, $rows));
            break;

        case 'push_asset':
            $relative = catalog_remote_safe_relative((string) ($req['relative_path'] ?? ''));
            $file = $_FILES['file'] ?? null;
            if ($relative === null || !is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                catalog_remote_out(400, ['ok' => false, 'message' => 'asset upload invalid']);
            }
            if (($file['size'] ?? 0) > 40 * 1024 * 1024) {
                catalog_remote_out(400, ['ok' => false, 'message' => 'asset too large']);
            }
            $dest = __DIR__ . '/' . $relative;
            $dir = dirname($dest);
            if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
                catalog_remote_out(500, ['ok' => false, 'message' => 'cannot create dir']);
            }
            $publicRoot = realpath(__DIR__);
            $dirReal = realpath($dir);
            if ($publicRoot === false || $dirReal === false || !str_starts_with($dirReal, $publicRoot)) {
                catalog_remote_out(400, ['ok' => false, 'message' => 'path rejected']);
            }
            if (!move_uploaded_file($file['tmp_name'], $dest)) {
                catalog_remote_out(500, ['ok' => false, 'message' => 'asset save failed']);
            }
            catalog_remote_out(200, ['ok' => true, 'path' => $relative]);
            break;

        case 'wallet_get':
        case 'wallet_save':
        case 'wallet_qr':
            $helper = __DIR__ . '/payment_wallet_helper.php';
            if (!is_file($helper)) {
                catalog_remote_out(200, ['ok' => false, 'message' => 'wallet helper missing']);
            }
            require_once $helper;
            $app = catalog_remote_app();
            if ($action === 'wallet_get') {
                $wallet = payment_wallet_get_config($conn, $app);
                catalog_remote_out(200, ['ok' => ($wallet['status'] ?? '') === 'success', 'wallet' => $wallet]);
            }
            if ($action === 'wallet_save') {
                $wallet = payment_wallet_save_config($conn, $req, 0, $app);
                catalog_remote_out(200, [
                    'ok' => ($wallet['status'] ?? '') === 'success',
                    'message' => $wallet['message'] ?? '',
                    'wallet' => $wallet,
                ]);
            }
            $qr = $_FILES['qr_image'] ?? [];
            $wallet = payment_wallet_save_uploaded_qr($conn, is_array($qr) ? $qr : [], 0, $app);
            catalog_remote_out(200, [
                'ok' => ($wallet['status'] ?? '') === 'success',
                'message' => $wallet['message'] ?? '',
                'wallet' => $wallet,
            ]);
            break;

        default:
            catalog_remote_out(400, ['ok' => false, 'message' => 'Invalid action']);
    }
} catch (Throwable $e) {
    catalog_remote_out(500, ['ok' => false, 'message' => 'catalog remote failed']);
}
