<?php
/**
 * ROOM MIC / SEAT COUNT API
 * Host switches room between 10, 15, 20, 30 mics. 30 mics = FREE.
 *
 * GET  ?action=list_options&room_id= optional
 * POST action=get_room_mic      room_id
 * POST action=switch_mic_count  room_id, user_id (host), mic_count (10|15|20|30)
 */
if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}
include 'config.php';
require_once __DIR__ . '/room_mic_seat_helpers.php';
require_once __DIR__ . '/room_seat_switch_helper.php';
require_once __DIR__ . '/user_exchange_helper.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

$req = room_mic_request_data();
$action = trim((string) ($req['action'] ?? ''));

if ($action === '') {
    room_mic_json(200, [
        'API_Title' => 'Room Mic Seat Count API',
        'base' => 'room_mic_seat_api.php',
        'actions' => [
            'list_options' => 'GET — 10/15/20/30 tiers + price_coins',
            'get_room_mic' => 'POST room_id',
            'switch_mic_count' => 'POST room_id, user_id (host), mic_count',
        ],
    ]);
}

if ($action === 'list_options') {
    $roomId = (int) ($req['room_id'] ?? 0);
    $options = room_mic_get_options($conn);
    $current = null;
    if ($roomId > 0) {
        if (function_exists('room_resolve_internal_id')) {
            $roomId = room_resolve_internal_id($conn, $roomId);
        }
        $current = room_mic_get_room_max_seats($conn, $roomId);
    }
    room_mic_json(200, [
        'status' => 'success',
        'message' => 'Mic seat options',
        'data' => [
            'options' => $options,
            'allowed_counts' => room_mic_allowed_counts(),
            'current_mic_count' => $current,
            'room_id' => $roomId > 0 ? $roomId : null,
        ],
    ]);
}

$roomId = (int) ($req['room_id'] ?? 0);
if ($roomId <= 0) {
    room_mic_json(400, ['status' => 'error', 'message' => 'Valid room_id is required']);
}
if (function_exists('room_resolve_internal_id')) {
    $roomId = room_resolve_internal_id($conn, $roomId);
}

if ($action === 'get_room_mic') {
    $max = room_mic_ensure_seat_rows($conn, $roomId);
    $cntStmt = $conn->prepare('SELECT COUNT(*) AS c FROM room_seats WHERE room_id = ? AND seat_number BETWEEN 1 AND ?');
    $seatRows = 0;
    if ($cntStmt) {
        $cntStmt->bind_param('ii', $roomId, $max);
        $cntStmt->execute();
        $seatRows = (int) ($cntStmt->get_result()->fetch_assoc()['c'] ?? 0);
        $cntStmt->close();
    }
    room_mic_json(200, [
        'status' => 'success',
        'data' => [
            'room_id' => $roomId,
            'mic_count' => $max,
            'seat_count' => $max,
            'seat_rows_in_db' => $seatRows,
        ],
    ]);
}

if ($action === 'switch_mic_count' || $action === 'confirm_mic_switch') {
    $userId = isset($req['user_id']) ? filter_var($req['user_id'], FILTER_VALIDATE_INT) : 0;
    $micCount = (int) ($req['mic_count'] ?? ($req['seat_count'] ?? 0));

    if ($userId <= 0) {
        room_mic_json(400, ['status' => 'error', 'message' => 'Valid user_id (room host) is required']);
    }
    if (!in_array($micCount, room_mic_allowed_counts(), true)) {
        room_mic_json(400, [
            'status' => 'error',
            'message' => 'mic_count must be one of: ' . implode(', ', room_mic_allowed_counts()),
        ]);
    }
    if (!room_mic_is_room_host($conn, $roomId, $userId)) {
        room_mic_json(403, ['status' => 'error', 'message' => 'Only room host can change mic count']);
    }

    $option = room_mic_find_option_price($conn, $micCount);
    if (!$option) {
        room_mic_json(400, ['status' => 'error', 'message' => 'Mic tier not configured']);
    }

    $price = (float) $option['price_coins'];
    if ($price > 0) {
        user_feature_block_exit_if($conn, (int) $userId, 'wallet');
    }
    $current = room_mic_get_room_max_seats($conn, $roomId);
    if ($micCount === $current) {
        $hostSet = $conn->query("SHOW COLUMNS FROM rooms LIKE 'mic_count_host_set'");
        if ($hostSet && $hostSet->num_rows > 0) {
            $mark = $conn->prepare('UPDATE rooms SET mic_count_host_set = 1 WHERE id = ?');
            if ($mark) {
                $mark->bind_param('i', $roomId);
                $mark->execute();
                $mark->close();
            }
        }
        room_mic_json(200, [
            'status' => 'success',
            'message' => 'Mic count already set',
            'data' => [
                'room_id' => $roomId,
                'mic_count' => $current,
                'coins_paid' => 0,
            ],
        ]);
    }

    $conn->begin_transaction();
    try {
        $coinsPaid = 0.0;
        $balance = null;
        if ($price > 0) {
            $cstmt = $conn->prepare('SELECT gold_coins FROM user_coins WHERE user_id = ? FOR UPDATE');
            $cstmt->bind_param('i', $userId);
            $cstmt->execute();
            $crow = $cstmt->get_result()->fetch_assoc();
            $cstmt->close();
            $balance = (float) ($crow['gold_coins'] ?? 0);
            if ($balance < $price) {
                throw new Exception('Insufficient gold coins. Need ' . $price . ', have ' . $balance);
            }
            $newBal = $balance - $price;
            $ustmt = $conn->prepare('UPDATE user_coins SET gold_coins = ?, updated_at = NOW() WHERE user_id = ?');
            $ustmt->bind_param('di', $newBal, $userId);
            $ustmt->execute();
            $ustmt->close();
            $coinsPaid = $price;
            $balance = $newBal;
        }

        $resize = room_mic_resize_seats($conn, $roomId, $micCount);
        $hostSet = $conn->query("SHOW COLUMNS FROM rooms LIKE 'mic_count_host_set'");
        if ($hostSet && $hostSet->num_rows > 0) {
            $mark = $conn->prepare('UPDATE rooms SET mic_count_host_set = 1 WHERE id = ?');
            if ($mark) {
                $mark->bind_param('i', $roomId);
                $mark->execute();
                $mark->close();
            }
        }

        $conn->commit();

        room_mic_broadcast_switch($conn, $roomId, $micCount, $current, $resize['vacated_seats']);

        room_mic_json(200, [
            'status' => 'success',
            'message' => 'Mic count updated to ' . $micCount,
            'data' => [
                'room_id' => $roomId,
                'mic_count' => $micCount,
                'seat_count' => $micCount,
                'previous_mic_count' => $current,
                'label' => $option['label'],
                'price_coins' => $price,
                'coins_paid' => $coinsPaid,
                'is_free' => $price <= 0,
                'gold_coins_balance' => $balance,
                'vacated_seats' => $resize['vacated_seats'],
            ],
        ]);
    } catch (Throwable $e) {
        $conn->rollback();
        room_mic_json(400, ['status' => 'error', 'message' => $e->getMessage()]);
    }
}

room_mic_json(400, ['status' => 'error', 'message' => 'Invalid action. Use list_options, get_room_mic, switch_mic_count']);
