<?php
/**
 * MIC THEME API — Mobile app
 * Day-based purchase: price_per_day × days (1 day = access until end of today).
 *
 * GET  ?action=list_themes
 * POST action=purchase_theme   user_id, theme_id, days
 * POST action=my_purchases     user_id
 * POST action=active_theme     user_id
 * POST action=select_theme     user_id, purchase_id
 */

if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}
include 'config.php';
require_once __DIR__ . '/mic_theme_helpers.php';
require_once __DIR__ . '/user_exchange_helper.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

mic_theme_ensure_tables($conn);
$req = mic_theme_request_data();
$action = trim((string) ($req['action'] ?? ''));

if ($action === '' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    mic_theme_json(200, [
        'API_Title' => 'Mic Theme API',
        'endpoints' => [
            'list_themes' => 'GET action=list_themes',
            'purchase_theme' => 'POST user_id, theme_id, days (1-365)',
            'my_purchases' => 'POST user_id',
            'active_theme' => 'POST user_id',
            'select_theme' => 'POST user_id, purchase_id',
        ],
    ]);
}

if ($action === 'list_themes') {
    $userId = mic_theme_resolve_user_id($conn, (int) ($req['user_id'] ?? 0));
    $stmt = $conn->query('SELECT * FROM mic_themes WHERE is_active = 1 ORDER BY id ASC');
    $themes = [];
    while ($row = $stmt->fetch_assoc()) {
        $themeId = (int) $row['id'];
        $durationPrices = mic_theme_get_duration_prices($conn, $themeId, true);
        $t = mic_theme_format_row($row, $durationPrices);
        $t['duration_options'] = $durationPrices;
        $t['owned_active'] = false;
        $t['expires_at'] = null;
        if ($userId > 0) {
            $chk = $conn->prepare('SELECT expires_at FROM mic_theme_purchases WHERE user_id = ? AND theme_id = ? AND is_active = 1 AND expires_at > NOW() ORDER BY expires_at DESC LIMIT 1');
            $tid = (int) $row['id'];
            $chk->bind_param('ii', $userId, $tid);
            $chk->execute();
            $r = $chk->get_result()->fetch_assoc();
            $chk->close();
            if ($r) {
                $t['owned_active'] = true;
                $t['expires_at'] = $r['expires_at'];
            }
        }
        $themes[] = $t;
    }
    mic_theme_json(200, ['status' => 'success', 'message' => 'Mic themes', 'data' => ['themes' => $themes]]);
}

$userId = mic_theme_resolve_user_id($conn, (int) ($req['user_id'] ?? 0));
if ($userId <= 0) {
    mic_theme_json(400, ['status' => 'error', 'message' => 'Valid user_id is required']);
}

if ($action === 'purchase_theme') {
    user_feature_block_exit_if($conn, $userId, 'wallet');
    $themeId = (int) ($req['theme_id'] ?? 0);
    $days = (int) ($req['days'] ?? 1);
    if ($themeId <= 0) {
        mic_theme_json(400, ['status' => 'error', 'message' => 'Valid theme_id is required']);
    }
    $durationId = (int) ($req['duration_id'] ?? 0);
    if ($days < 1 || $days > 365) {
        mic_theme_json(400, ['status' => 'error', 'message' => 'days must be between 1 and 365']);
    }

    $tstmt = $conn->prepare('SELECT * FROM mic_themes WHERE id = ? AND is_active = 1 LIMIT 1');
    $tstmt->bind_param('i', $themeId);
    $tstmt->execute();
    $theme = $tstmt->get_result()->fetch_assoc();
    $tstmt->close();
    if (!$theme) {
        mic_theme_json(404, ['status' => 'error', 'message' => 'Mic theme not found or inactive']);
    }

    $durationRow = null;
    if ($durationId > 0) {
        $dstmt = $conn->prepare('SELECT id, days, price_coins FROM mic_theme_duration_prices WHERE id = ? AND theme_id = ? AND is_active = 1 LIMIT 1');
        $dstmt->bind_param('ii', $durationId, $themeId);
        $dstmt->execute();
        $durationRow = $dstmt->get_result()->fetch_assoc();
        $dstmt->close();
        if (!$durationRow) {
            mic_theme_json(400, ['status' => 'error', 'message' => 'Invalid duration_id for this theme']);
        }
        $days = (int) $durationRow['days'];
    } else {
        $durationRow = mic_theme_find_duration_price($conn, $themeId, $days);
    }

    if ($durationRow) {
        $totalCost = round((float) $durationRow['price_coins'], 2);
        $durationId = (int) $durationRow['id'];
    } else {
        $pricePerDay = (float) $theme['price_per_day'];
        if ($pricePerDay <= 0) {
            mic_theme_json(400, ['status' => 'error', 'message' => 'No price package for selected days. Admin must add duration price (1 day, 2 days, etc.)']);
        }
        $totalCost = round($pricePerDay * $days, 2);
        $durationId = 0;
    }

    $conn->begin_transaction();
    try {
        $cstmt = $conn->prepare('SELECT gold_coins FROM user_coins WHERE user_id = ? FOR UPDATE');
        $cstmt->bind_param('i', $userId);
        $cstmt->execute();
        $coins = $cstmt->get_result()->fetch_assoc();
        $cstmt->close();
        $balance = (float) ($coins['gold_coins'] ?? 0);
        if ($balance < $totalCost) {
            throw new Exception('Insufficient gold coins. Need ' . $totalCost . ', have ' . $balance);
        }

        $existingExpires = null;
        $exist = $conn->prepare('SELECT id, expires_at FROM mic_theme_purchases WHERE user_id = ? AND theme_id = ? AND is_active = 1 AND expires_at > NOW() ORDER BY expires_at DESC LIMIT 1');
        $exist->bind_param('ii', $userId, $themeId);
        $exist->execute();
        $existRow = $exist->get_result()->fetch_assoc();
        $exist->close();
        if ($existRow) {
            $existingExpires = $existRow['expires_at'];
        }

        $expiresAt = mic_theme_calc_expiry($existingExpires, $days);
        $newBalance = $balance - $totalCost;
        $ustmt = $conn->prepare('UPDATE user_coins SET gold_coins = ?, updated_at = NOW() WHERE user_id = ?');
        $ustmt->bind_param('di', $newBalance, $userId);
        $ustmt->execute();
        $ustmt->close();

        if ($existRow) {
            $pid = (int) $existRow['id'];
            $up = $conn->prepare('UPDATE mic_theme_purchases SET days_purchased = days_purchased + ?, coins_paid = coins_paid + ?, expires_at = ?, purchased_at = NOW() WHERE id = ?');
            $up->bind_param('idsi', $days, $totalCost, $expiresAt, $pid);
            $up->execute();
            $up->close();
            $purchaseId = $pid;
        } else {
            $ins = $conn->prepare('INSERT INTO mic_theme_purchases (user_id, theme_id, days_purchased, coins_paid, expires_at) VALUES (?, ?, ?, ?, ?)');
            $ins->bind_param('iiids', $userId, $themeId, $days, $totalCost, $expiresAt);
            $ins->execute();
            $purchaseId = (int) $ins->insert_id;
            $ins->close();
        }

        $act = $conn->prepare('INSERT INTO mic_theme_user_active (user_id, purchase_id, theme_id) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE purchase_id = VALUES(purchase_id), theme_id = VALUES(theme_id), updated_at = NOW()');
        $act->bind_param('iii', $userId, $purchaseId, $themeId);
        $act->execute();
        $act->close();

        $conn->commit();

        mic_theme_json(200, [
            'status' => 'success',
            'message' => 'Mic theme purchased',
            'data' => [
                'purchase_id' => $purchaseId,
                'user_id' => $userId,
                'theme_id' => $themeId,
                'theme_name' => $theme['name'],
                'days' => $days,
                'duration_id' => $durationId,
                'coins_paid' => $totalCost,
                'price_per_day' => $days > 0 ? round($totalCost / $days, 2) : $totalCost,
                'expires_at' => $expiresAt,
                'theme_url' => mic_theme_public_url($theme['theme_file']),
                'preview_url' => mic_theme_public_url($theme['preview_file'] ?? null),
                'gold_coins_balance' => $newBalance,
            ],
        ]);
    } catch (Throwable $e) {
        $conn->rollback();
        mic_theme_json(400, ['status' => 'error', 'message' => $e->getMessage()]);
    }
}

if ($action === 'my_purchases') {
    $stmt = $conn->prepare('
        SELECT p.*, t.name, t.theme_file, t.preview_file, t.price_per_day
        FROM mic_theme_purchases p
        JOIN mic_themes t ON t.id = p.theme_id
        WHERE p.user_id = ?
        ORDER BY p.expires_at DESC
        LIMIT 100
    ');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $res = $stmt->get_result();
    $items = [];
    while ($row = $res->fetch_assoc()) {
        $active = (int) $row['is_active'] === 1 && strtotime($row['expires_at']) > time();
        $items[] = [
            'purchase_id' => (int) $row['id'],
            'theme_id' => (int) $row['theme_id'],
            'name' => $row['name'],
            'days_purchased' => (int) $row['days_purchased'],
            'coins_paid' => (float) $row['coins_paid'],
            'purchased_at' => $row['purchased_at'],
            'expires_at' => $row['expires_at'],
            'is_valid' => $active,
            'theme_url' => mic_theme_public_url($row['theme_file']),
            'preview_url' => mic_theme_public_url($row['preview_file'] ?? null),
            'price_per_day' => (float) $row['price_per_day'],
        ];
    }
    $stmt->close();
    mic_theme_json(200, ['status' => 'success', 'message' => 'Purchases', 'data' => ['purchases' => $items]]);
}

if ($action === 'active_theme') {
    $stmt = $conn->prepare('
        SELECT a.purchase_id, a.theme_id, p.expires_at, t.name, t.theme_file, t.preview_file
        FROM mic_theme_user_active a
        JOIN mic_theme_purchases p ON p.id = a.purchase_id
        JOIN mic_themes t ON t.id = a.theme_id
        WHERE a.user_id = ? AND p.is_active = 1 AND p.expires_at > NOW()
        LIMIT 1
    ');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        mic_theme_json(200, ['status' => 'success', 'message' => 'No active mic theme', 'data' => ['has_active' => false]]);
    }
    mic_theme_json(200, [
        'status' => 'success',
        'message' => 'Active mic theme',
        'data' => [
            'has_active' => true,
            'purchase_id' => (int) $row['purchase_id'],
            'theme_id' => (int) $row['theme_id'],
            'name' => $row['name'],
            'expires_at' => $row['expires_at'],
            'theme_url' => mic_theme_public_url($row['theme_file']),
            'preview_url' => mic_theme_public_url($row['preview_file'] ?? null),
        ],
    ]);
}

if ($action === 'select_theme') {
    $purchaseId = (int) ($req['purchase_id'] ?? 0);
    if ($purchaseId <= 0) {
        mic_theme_json(400, ['status' => 'error', 'message' => 'Valid purchase_id is required']);
    }
    $stmt = $conn->prepare('
        SELECT p.id, p.theme_id, t.theme_file, t.preview_file, t.name, p.expires_at
        FROM mic_theme_purchases p
        JOIN mic_themes t ON t.id = p.theme_id
        WHERE p.id = ? AND p.user_id = ? AND p.is_active = 1 AND p.expires_at > NOW()
        LIMIT 1
    ');
    $stmt->bind_param('ii', $purchaseId, $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        mic_theme_json(400, ['status' => 'error', 'message' => 'Purchase not found or expired']);
    }
    $tid = (int) $row['theme_id'];
    $act = $conn->prepare('INSERT INTO mic_theme_user_active (user_id, purchase_id, theme_id) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE purchase_id = VALUES(purchase_id), theme_id = VALUES(theme_id), updated_at = NOW()');
    $act->bind_param('iii', $userId, $purchaseId, $tid);
    $act->execute();
    $act->close();
    mic_theme_json(200, [
        'status' => 'success',
        'message' => 'Mic theme selected',
        'data' => [
            'purchase_id' => $purchaseId,
            'theme_id' => $tid,
            'name' => $row['name'],
            'expires_at' => $row['expires_at'],
            'theme_url' => mic_theme_public_url($row['theme_file']),
            'preview_url' => mic_theme_public_url($row['preview_file'] ?? null),
        ],
    ]);
}

mic_theme_json(400, ['status' => 'error', 'message' => 'Invalid action. Use list_themes, purchase_theme, my_purchases, active_theme, select_theme']);
