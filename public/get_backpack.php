<?php
/**
 * GET USER BACKPACK API
 * Retrieves all items purchased by a specific user.
 * Method: POST (or GET)
 */

if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}
include 'config.php';
require_once __DIR__ . '/shaheen_public_url.php';
require_once __DIR__ . '/diamond_return_helper.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/api_cache_helper.php';
require_once __DIR__ . '/svip_equipment_helper.php';
require_once __DIR__ . '/vip_equipment_helper.php';
require_once __DIR__ . '/cosmetic_expiry_helper.php';
require_once __DIR__ . '/room_headwear_helper.php';
if (is_file(__DIR__ . '/room_effects_helpers.php')) {
    require_once __DIR__ . '/room_effects_helpers.php';
    if (isset($conn) && $conn instanceof mysqli && function_exists('room_effects_ensure_schema')) {
        room_effects_ensure_schema($conn);
    }
}

// 1. Allow Mobile App Access
header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, GET");

// 2. Capture Input (user_id)
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = [];
}
$req = array_merge($_GET, $_POST, $input);
if (isset($req['action']) && in_array($req['action'], ['set_backpack_equip', 'equip_ride', 'unequip_ride'], true)) {
    require __DIR__ . '/room_effects_api.php';
    exit;
}

$user_id = unique_id_from_req($conn, $req, 'user_id');
$includeRoomHeadwear = isset($req['include_room_headwear']) && (string) $req['include_room_headwear'] !== '' && (string) $req['include_room_headwear'] !== '0';
mall_schema_ensure($conn);

// Validate User ID
if ($user_id <= 0) {
    echo json_encode([
        "status" => "error", 
        "message" => "Valid User ID is required"
    ]);
    exit;
}

$user_id = gift_resolve_user_id($conn, $user_id);
if ($user_id <= 0) {
    echo json_encode([
        "status" => "error",
        "message" => "User not found"
    ]);
    exit;
}

try {
    cosmetic_expiry_apply_user($conn, $user_id);
    // 3. Query the Backpack
    // We JOIN with 'mall_items' to get the name and images.
    // We also calculate 'days_remaining' for convenience.
    $sql = "
        SELECT 
            b.id as backpack_id,
            b.item_id,
            b.item_category,
            b.is_equipped,
            b.expires_at,
            m.item_name,
            m.image_url,
            m.svga_url,
            DATEDIFF(b.expires_at, NOW()) as days_remaining,
            CASE 
                WHEN " . cosmetic_expiry_past_sql('b.expires_at') . " THEN 'expired'
                WHEN COALESCE(b.is_equipped, 0) = 1 THEN 'active'
                ELSE 'inactive'
            END as status
        FROM backpack b
        JOIN mall_items m ON b.item_id = m.id
        WHERE b.user_id = ?
        ORDER BY b.expires_at DESC
    ";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    $backpack_items = [];
    $active_count = 0;
    $equippedRoomHeadwearId = $includeRoomHeadwear ? room_headwear_equipped_backpack_id($conn, $user_id) : 0;

    while ($row = $result->fetch_assoc()) {
        $isRoomHeadwear = mall_is_room_headwear($row['item_category'] ?? '');
        if ($isRoomHeadwear && !$includeRoomHeadwear) {
            continue;
        }
        $media = mall_item_media_fields($row);
        $row['image_url'] = $media['image_url'];
        if ($isRoomHeadwear) {
            $row['svga_url'] = $media['svga_url'];
        } else {
            $row['svga_url'] = !empty($row['svga_url']) ? mall_public_media_url($row['svga_url']) : '';
        }
        $row['animation_url'] = $media['animation_url'];
        $row['frame_url'] = $media['frame_url'];
        $expired = ($row['status'] ?? '') === 'expired' || cosmetic_expiry_is_past($row['expires_at'] ?? null);
        if ($expired) {
            $row['status'] = 'expired';
            $row['is_equipped'] = false;
            $row['is_active'] = false;
        } elseif ($isRoomHeadwear) {
            $equipped = $equippedRoomHeadwearId > 0 && (int) $row['backpack_id'] === $equippedRoomHeadwearId;
            $row['is_equipped'] = $equipped;
            $row['is_active'] = $equipped;
            $row['status'] = $equipped ? 'active' : 'inactive';
            $row['expires_at'] = mall_iso_expires($row['expires_at'] ?? null);
        } else {
            $row['is_equipped'] = (int) ($row['is_equipped'] ?? 0) === 1;
            $row['is_active'] = $row['is_equipped'];
        }

        // Count how many are active
        if ($row['status'] === 'active') {
            $active_count++;
        }

        $backpack_items[] = $row;
    }

    $svipPayload = svip_equipment_payload($conn, $user_id);
    $vipEquipped = vip_equipment_get($conn, $user_id);
    $payload = [
        "status" => "success",
        "message" => "Backpack retrieved successfully",
        "data" => [
            "total_items" => count($backpack_items),
            "active_items" => $active_count,
            "equipped" => $vipEquipped,
            "vip_equipped" => $vipEquipped,
            "svip_equipped" => $svipPayload['equipped'] ?? svip_equipment_for_level($conn, $user_id, (int) ($svipPayload['svip_level'] ?? 0)),
            "svip_equipment" => $svipPayload,
            "items" => $backpack_items
        ]
    ];

    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

} catch (Exception $e) {
    echo json_encode([
        "status" => "error",
        "message" => "Database error: " . $e->getMessage()
    ]);
}
?>





















































































