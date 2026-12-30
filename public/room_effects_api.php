<?php
/**
 * Room special effects settings (owner toggles). Sukoon + Oniza.
 *
 * GET/POST action=get_room_effects       room_id
 * POST action=update_room_effects        room_id, user_id, gift_special_effects_enabled?, room_entry_special_effects_enabled?, game_win_banner_enabled?
 * POST action=equip_ride                 user_id, backpack_id  (backpack_id=0 unequips)
 * POST action=unequip_ride|clear_ride    user_id
 * GET/POST action=get_equipped_ride      user_id
 */
if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}
include 'config.php';
require_once __DIR__ . '/room_effects_helpers.php';
require_once __DIR__ . '/cosmetic_expiry_helper.php';
if (is_file(__DIR__ . '/unique_id_history_helpers.php')) {
    require_once __DIR__ . '/unique_id_history_helpers.php';
}
if (is_file(__DIR__ . '/api_cache_helper.php')) {
    require_once __DIR__ . '/api_cache_helper.php';
}
if (is_file(__DIR__ . '/vip_equipment_helper.php')) {
    require_once __DIR__ . '/vip_equipment_helper.php';
}
if (is_file(__DIR__ . '/backpack_equip_broadcast_helper.php')) {
    require_once __DIR__ . '/backpack_equip_broadcast_helper.php';
}
require_once __DIR__ . '/room_headwear_helper.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

/** Deploy fingerprint — if live docs lack this, PHP files are not deployed yet. */
const ROOM_EFFECTS_API_VERSION = 'global_gifts_v1';

if (!room_effects_is_sukoon()) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Room effects API is not available on this app',
        'code' => 'disabled',
        'version' => ROOM_EFFECTS_API_VERSION,
    ]);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = [];
}
$req = array_merge($_GET, $_POST, $input);
$action = trim((string) ($req['action'] ?? ''));

if ($action === '') {
    echo json_encode([
        'API_Title' => 'Room Special Effects API',
        'base' => 'room_effects_api.php',
        'version' => ROOM_EFFECTS_API_VERSION,
        'actions' => [
            'get_room_effects' => 'GET/POST room_id',
            'update_room_effects' => 'POST room_id, user_id, gift_special_effects_enabled?, room_entry_special_effects_enabled?, game_win_banner_enabled?, global_gifts_enabled? (owner or room admin)',
            'equip_ride' => 'POST user_id, backpack_id — equip ride; backpack_id=0 unequips',
            'unequip_ride' => 'POST user_id — clear equipped mall ride',
            'clear_ride' => 'Alias of unequip_ride',
            'get_equipped_ride' => 'GET/POST user_id — current equipped mall ride / entry_effect',
            'set_backpack_equip' => 'POST user_id, slot, equipped, item_id?, backpack_id?, item_category? — toggle backpack equip and broadcast live_look',
        ],
        'websocket_events' => [
            'room:effects_updated' => 'Broadcast when owner toggles gift, entry, or game-win banner',
            'room:entry_effect' => 'Broadcast ride/entry FX when user joins (if enabled)',
            'user:joined' => 'Includes both flags + entry_effect when applicable',
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

room_effects_ensure_schema($conn);

/**
 * Resolve app user_id (supports unique_user_id).
 */
$resolveUserId = static function (array $req) use ($conn): int {
    if (function_exists('unique_id_from_req')) {
        $id = (int) unique_id_from_req($conn, $req, 'user_id');
        if ($id > 0) {
            return $id;
        }
    }
    return (int) ($req['user_id'] ?? 0);
};

$bustBackpackCache = static function (int $userId): void {
    if ($userId <= 0 || !function_exists('api_cache_key') || !function_exists('api_cache_delete')) {
        return;
    }
    api_cache_delete(api_cache_key('backpack', ['u' => $userId]));
};

if ($action === 'get_room_effects') {
    $roomId = (int) ($req['room_id'] ?? 0);
    if ($roomId <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Valid room_id is required', 'version' => ROOM_EFFECTS_API_VERSION]);
        exit;
    }
    $settings = room_effects_get_settings($conn, $roomId);
    echo json_encode(array_merge([
        'status' => 'success',
        'message' => 'Room effects settings',
        'version' => ROOM_EFFECTS_API_VERSION,
    ], $settings, [
        'data' => array_merge(['room_id' => $roomId], $settings),
    ]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'update_room_effects') {
    $roomId = (int) ($req['room_id'] ?? 0);
    $userId = $resolveUserId($req);
    if ($roomId <= 0 || $userId <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Valid room_id and user_id are required', 'version' => ROOM_EFFECTS_API_VERSION]);
        exit;
    }

    $changes = [];
    foreach (room_effects_flag_names() as $flag) {
        $parsed = room_effects_parse_flag($req, $flag);
        if ($parsed !== null) {
            $changes[$flag] = $parsed;
        }
    }
    if ($changes === []) {
        echo json_encode(['status' => 'error', 'message' => 'Provide at least one effects flag to update', 'version' => ROOM_EFFECTS_API_VERSION]);
        exit;
    }

    $result = room_effects_update_settings($conn, $roomId, $userId, $changes);
    if (!$result['ok']) {
        echo json_encode(['status' => 'error', 'message' => $result['message'] ?? 'Update failed', 'version' => ROOM_EFFECTS_API_VERSION]);
        exit;
    }

    echo json_encode(array_merge([
        'status' => 'success',
        'message' => 'Room effects updated',
        'version' => ROOM_EFFECTS_API_VERSION,
    ], $result['settings'], [
        'data' => array_merge(['room_id' => $roomId, 'updated_by' => $userId], $result['settings']),
    ]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'equip_ride') {
    $userId = $resolveUserId($req);
    $backpackId = (int) ($req['backpack_id'] ?? 0);
    $result = room_effects_equip_ride($conn, $userId, $backpackId);
    if (!$result['ok']) {
        echo json_encode(['status' => 'error', 'message' => $result['message'] ?? 'Equip failed', 'version' => ROOM_EFFECTS_API_VERSION]);
        exit;
    }
    $bustBackpackCache($userId);
    $equipped = !empty($result['equipped']);
    echo json_encode([
        'status' => 'success',
        'message' => $equipped
            ? 'Ride equipped for room entry effects'
            : 'Ride unequipped',
        'version' => ROOM_EFFECTS_API_VERSION,
        'data' => $result,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'unequip_ride' || $action === 'clear_ride') {
    $userId = $resolveUserId($req);
    // backpack_id=0 path clears all rides for this user
    $result = room_effects_equip_ride($conn, $userId, 0);
    if (!$result['ok']) {
        echo json_encode(['status' => 'error', 'message' => $result['message'] ?? 'Unequip failed', 'version' => ROOM_EFFECTS_API_VERSION]);
        exit;
    }
    $bustBackpackCache($userId);
    echo json_encode([
        'status' => 'success',
        'message' => 'Ride unequipped',
        'version' => ROOM_EFFECTS_API_VERSION,
        'data' => $result,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'get_equipped_ride') {
    $userId = $resolveUserId($req);
    if ($userId <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Valid user_id is required', 'version' => ROOM_EFFECTS_API_VERSION]);
        exit;
    }
    $entry = room_effects_get_equipped_mall_ride($conn, $userId);
    echo json_encode([
        'status' => 'success',
        'message' => $entry ? 'Equipped mall ride' : 'No equipped mall ride',
        'version' => ROOM_EFFECTS_API_VERSION,
        'equipped' => $entry !== null,
        'data' => [
            'user_id' => $userId,
            'entry_effect' => $entry,
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'set_backpack_equip') {
    $userId = $resolveUserId($req);
    if ($userId <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Valid user_id is required', 'version' => ROOM_EFFECTS_API_VERSION]);
        exit;
    }

    mall_schema_ensure($conn);
    $slot = strtolower(trim((string) ($req['slot'] ?? '')));
    $itemCategoryEarly = strtolower(trim((string) ($req['item_category'] ?? '')));
    if ($slot === 'room_headwear' || $itemCategoryEarly === 'room_headwear') {
        $rawEquipped = $req['equipped'] ?? null;
        $validFlag = false;
        $equipped = function_exists('vip_equipment_parse_flag')
            ? vip_equipment_parse_flag($rawEquipped, $validFlag)
            : (bool) $rawEquipped;
        if (!$validFlag) {
            echo json_encode(['status' => 'error', 'message' => 'equipped must be true or false']);
            exit;
        }
        $backpackId = (int) ($req['backpack_id'] ?? 0);
        if (!$equipped || $backpackId <= 0) {
            room_headwear_clear_slot($conn, $userId);
            $bustBackpackCache($userId);
            echo json_encode(['status' => 'success', 'message' => 'Room headwear unequipped']);
            exit;
        }
        $equip = room_headwear_equip_backpack($conn, $userId, $backpackId);
        $bustBackpackCache($userId);
        if (empty($equip['ok'])) {
            echo json_encode(['status' => 'error', 'message' => $equip['message'] ?? 'Could not equip item']);
            exit;
        }
        echo json_encode(['status' => 'success', 'message' => 'Room headwear equipped']);
        exit;
    }
    $rawEquipped = $req['equipped'] ?? null;
    $validFlag = false;
    $equipped = function_exists('vip_equipment_parse_flag')
        ? vip_equipment_parse_flag($rawEquipped, $validFlag)
        : (bool) $rawEquipped;

    if (!$validFlag) {
        echo json_encode(['status' => 'error', 'message' => 'equipped must be true or false']);
        exit;
    }

    $backpackId = (int) ($req['backpack_id'] ?? 0);
    $itemId = (int) ($req['item_id'] ?? 0);
    $itemCategory = strtolower(trim((string) ($req['item_category'] ?? '')));

    if ($itemCategory === '' && $slot !== '') {
        $itemCategory = $slot;
    }
    if ($itemCategory === 'frame') {
        $categoryCandidates = ['frame', 'headwear'];
    } elseif ($itemCategory === 'headwear') {
        $categoryCandidates = ['headwear', 'frame'];
    } elseif (in_array($itemCategory, ['ride', 'car', 'vehicle'], true)) {
        $categoryCandidates = ['ride', 'car', 'vehicle'];
    } elseif (in_array($itemCategory, ['bubble', 'chat_bubble'], true)) {
        $categoryCandidates = ['bubble', 'chat_bubble'];
    } elseif ($itemCategory !== '') {
        $categoryCandidates = [$itemCategory];
    } else {
        $categoryCandidates = [];
    }

    $targetRow = null;
    if ($backpackId > 0) {
        $bStmt = $conn->prepare("SELECT b.*, m.category AS mall_category, m.item_name, m.image_url, m.svga_url FROM backpack b LEFT JOIN mall_items m ON m.id = b.item_id WHERE b.id = ? AND b.user_id = ? LIMIT 1");
        if ($bStmt) {
            $bStmt->bind_param('ii', $backpackId, $userId);
            $bStmt->execute();
            $targetRow = $bStmt->get_result()->fetch_assoc();
            $bStmt->close();
        }
    }
    if (!$targetRow && $itemId > 0) {
        $stillValidItem = cosmetic_expiry_still_valid_sql('b.expires_at');
        $bStmt = $conn->prepare("SELECT b.*, m.category AS mall_category, m.item_name, m.image_url, m.svga_url FROM backpack b LEFT JOIN mall_items m ON m.id = b.item_id WHERE b.user_id = ? AND b.item_id = ? AND {$stillValidItem} ORDER BY b.expires_at DESC LIMIT 1");
        if ($bStmt) {
            $bStmt->bind_param('ii', $userId, $itemId);
            $bStmt->execute();
            $targetRow = $bStmt->get_result()->fetch_assoc();
            $bStmt->close();
        }
    }
    if (!$targetRow && !empty($categoryCandidates)) {
        $catList = "'" . implode("','", array_map([$conn, 'real_escape_string'], $categoryCandidates)) . "'";
        $stillValid = cosmetic_expiry_still_valid_sql('b.expires_at');
        $q = $conn->query("SELECT b.*, m.category AS mall_category, m.item_name, m.image_url, m.svga_url FROM backpack b LEFT JOIN mall_items m ON m.id = b.item_id WHERE b.user_id = {$userId} AND (b.item_category IN ({$catList}) OR m.category IN ({$catList})) AND {$stillValid} ORDER BY b.is_equipped DESC, b.expires_at DESC LIMIT 1");
        if ($q && $q->num_rows > 0) {
            $targetRow = $q->fetch_assoc();
        }
    }

    require_once __DIR__ . '/cosmetic_expiry_helper.php';
    $targetCat = strtolower(trim((string) (($targetRow['item_category'] ?? '') !== '' ? ($targetRow['item_category'] ?? '') : ($targetRow['mall_category'] ?? ''))));
    if ($targetRow && mall_is_room_headwear($targetCat)) {
        echo json_encode(['status' => 'error', 'message' => 'Use slot room_headwear for this item']);
        exit;
    }
    if ($equipped && (!$targetRow || cosmetic_is_expired($targetRow['expires_at'] ?? null))) {
        echo json_encode(['status' => 'error', 'message' => 'Active backpack item required']);
        exit;
    }

    $targetBackpackId = (int) ($targetRow['id'] ?? $backpackId);
    $targetItemId = (int) ($targetRow['item_id'] ?? $itemId);
    $effectiveCategory = (string) ($targetRow['item_category'] ?? ($targetRow['mall_category'] ?? $itemCategory));
    if ($effectiveCategory === '') {
        $effectiveCategory = $slot;
    }

    $isRide = in_array(strtolower($slot), ['ride', 'car', 'vehicle'], true)
        || in_array(strtolower($effectiveCategory), ['ride', 'car', 'vehicle'], true);

    if ($targetRow && cosmetic_expiry_is_past(isset($targetRow['expires_at']) ? (string) $targetRow['expires_at'] : null)) {
        if ($targetBackpackId > 0) {
            $clear = $conn->prepare('UPDATE backpack SET is_equipped = 0 WHERE id = ? AND user_id = ?');
            if ($clear) {
                $clear->bind_param('ii', $targetBackpackId, $userId);
                $clear->execute();
                $clear->close();
            }
        }
        if ($equipped) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Item expired',
                'version' => ROOM_EFFECTS_API_VERSION,
            ]);
            exit;
        }
        $equipped = false;
    }

    if ($equipped) {
        if (!empty($categoryCandidates)) {
            $catPlaceholders = "'" . implode("','", array_map([$conn, 'real_escape_string'], $categoryCandidates)) . "'";
            $conn->query("UPDATE backpack b LEFT JOIN mall_items m ON m.id = b.item_id SET b.is_equipped = 0 WHERE b.user_id = {$userId} AND (b.item_category IN ({$catPlaceholders}) OR m.category IN ({$catPlaceholders}))");
        }
        if ($targetBackpackId > 0) {
            $upd = $conn->prepare("UPDATE backpack SET is_equipped = 1 WHERE id = ? AND user_id = ? AND " . cosmetic_expiry_still_valid_sql('expires_at') . "");
            if ($upd) {
                $upd->bind_param('ii', $targetBackpackId, $userId);
                $upd->execute();
                $upd->close();
            }
        } elseif ($targetItemId > 0) {
            $upd = $conn->prepare("UPDATE backpack SET is_equipped = 1 WHERE user_id = ? AND item_id = ? AND " . cosmetic_expiry_still_valid_sql('expires_at') . "");
            if ($upd) {
                $upd->bind_param('ii', $userId, $targetItemId);
                $upd->execute();
                $upd->close();
            }
        }

        if ($isRide && function_exists('room_effects_equip_ride')) {
            room_effects_equip_ride($conn, $userId, $targetBackpackId);
        }
    } else {
        if ($targetBackpackId > 0) {
            $upd = $conn->prepare("UPDATE backpack SET is_equipped = 0 WHERE id = ? AND user_id = ?");
            if ($upd) {
                $upd->bind_param('ii', $targetBackpackId, $userId);
                $upd->execute();
                $upd->close();
            }
        } elseif ($targetItemId > 0) {
            $upd = $conn->prepare("UPDATE backpack SET is_equipped = 0 WHERE user_id = ? AND item_id = ?");
            if ($upd) {
                $upd->bind_param('ii', $userId, $targetItemId);
                $upd->execute();
                $upd->close();
            }
        } elseif (!empty($categoryCandidates)) {
            $catPlaceholders = "'" . implode("','", array_map([$conn, 'real_escape_string'], $categoryCandidates)) . "'";
            $conn->query("UPDATE backpack b LEFT JOIN mall_items m ON m.id = b.item_id SET b.is_equipped = 0 WHERE b.user_id = {$userId} AND (b.item_category IN ({$catPlaceholders}) OR m.category IN ({$catPlaceholders}))");
        }

        if ($isRide && function_exists('room_effects_equip_ride')) {
            room_effects_equip_ride($conn, $userId, 0);
        }
    }

    $bustBackpackCache($userId);

    // Broadcast backpack:equipped with live_look: true
    if (function_exists('backpack_equip_broadcast_after_save')) {
        $broadcastParams = $req;
        $broadcastParams['user_id'] = $userId;
        $broadcastParams['slot'] = $slot ?: $effectiveCategory;
        $broadcastParams['equipped'] = $equipped;
        $broadcastParams['item_id'] = $targetItemId;
        $broadcastParams['backpack_id'] = $targetBackpackId;
        $broadcastParams['item_category'] = $effectiveCategory;
        $broadcastParams['play_mall_ride'] = $isRide && $equipped;
        if (!empty($targetRow['item_name'])) {
            $broadcastParams['item_name'] = $targetRow['item_name'];
        }
        if (!empty($targetRow['image_url'])) {
            $broadcastParams['image_url'] = $targetRow['image_url'];
        }
        if (!empty($targetRow['svga_url'])) {
            $broadcastParams['svga_url'] = $targetRow['svga_url'];
        }
        backpack_equip_broadcast_after_save($conn, $userId, $broadcastParams);
    }

    echo json_encode([
        'status' => 'success',
        'message' => $equipped ? 'Backpack item equipped' : 'Backpack item unequipped',
        'version' => ROOM_EFFECTS_API_VERSION,
        'data' => [
            'user_id' => $userId,
            'slot' => $slot ?: $effectiveCategory,
            'equipped' => $equipped,
            'item_id' => $targetItemId,
            'backpack_id' => $targetBackpackId,
            'item_category' => $effectiveCategory,
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Invalid action', 'version' => ROOM_EFFECTS_API_VERSION]);
