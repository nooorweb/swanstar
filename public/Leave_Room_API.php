<?php
include 'config.php';
require_once __DIR__ . '/diamond_return_helper.php';
require_once __DIR__ . '/room_seat_switch_helper.php';
require_once __DIR__ . '/api_cache_helper.php';
header('Content-Type: application/json');

/**
 * LEAVE ROOM API
 * Leaves room, vacates seat, and pushes realtime seat updates.
 * Endpoint: Leave_Room_API.php
 * Method: POST
 * Parameters: user_id, room_id (roomc_id also accepted)
 */

$rawInput = (string) file_get_contents('php://input');
$jsonInput = json_decode($rawInput, true);
if (is_array($jsonInput)) {
    foreach ($jsonInput as $k => $v) {
        if (!isset($_POST[$k])) {
            $_POST[$k] = $v;
        }
    }
} elseif ($_POST === [] && $rawInput !== '' && strpos($rawInput, '=') !== false) {
    $formInput = [];
    parse_str($rawInput, $formInput);
    if (is_array($formInput)) {
        $_POST = $formInput;
    }
}

$user_ref_raw = $_POST['user_id'] ?? $_POST['userId'] ?? $_GET['user_id'] ?? $_GET['userId'] ?? '';
$user_ref = 0;
if (function_exists('unique_id_resolve_user_id')) {
    $user_ref = unique_id_resolve_user_id($conn, $user_ref_raw);
} elseif (ctype_digit((string) $user_ref_raw)) {
    $user_ref = (int) $user_ref_raw;
}
$room_ref_raw = trim((string) ($_POST['room_id'] ?? $_POST['roomId'] ?? $_POST['roomc_id'] ?? $_GET['room_id'] ?? $_GET['roomId'] ?? $_GET['roomc_id'] ?? ''));
$roomc_id_raw = trim((string) ($_POST['roomc_id'] ?? $_GET['roomc_id'] ?? ''));
$room_id = ctype_digit($room_ref_raw) ? (int) $room_ref_raw : 0;
if ($room_id > 0 && function_exists('room_resolve_internal_id')) {
    $resolvedRoom = room_resolve_internal_id($conn, $room_id, false);
    if ($resolvedRoom > 0) {
        $room_id = $resolvedRoom;
    }
}
if ($room_id <= 0 && ($room_ref_raw !== '' || $roomc_id_raw !== '')) {
    $codeRef = $room_ref_raw !== '' ? $room_ref_raw : $roomc_id_raw;
    if (preg_match('/^[a-z0-9_-]{1,32}$/iD', $codeRef)) {
        $codeStmt = $conn->prepare('SELECT id FROM rooms WHERE room_code = ? LIMIT 1');
        if ($codeStmt) {
            $codeStmt->bind_param('s', $codeRef);
            $codeStmt->execute();
            $codeRow = $codeStmt->get_result()->fetch_assoc();
            $codeStmt->close();
            if ($codeRow) {
                $room_id = (int) $codeRow['id'];
            }
        }
    }
}

if ($user_ref <= 0 || $room_id <= 0) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Missing required fields: user_id and room_id',
    ]);
    exit;
}

try {
    $user_ids = room_seat_user_id_candidates($conn, $user_ref);
    if (empty($user_ids)) {
        $user_ids = [$user_ref];
    }

    $placeholders = implode(',', array_fill(0, count($user_ids), '?'));
    $types = 'i' . str_repeat('i', count($user_ids));

    $vacateResult = room_seat_vacate_user($conn, $room_id, $user_ref);
    $vacatedSeat = 0;
    if (!empty($vacateResult['ok'])) {
        $vacatedSeat = (int) ($vacateResult['seat_number'] ?? 0);
    }
    if ($vacatedSeat <= 0 && function_exists('room_seat_find_user_seat')) {
        $foundSeat = room_seat_find_user_seat($conn, $room_id, $user_ref);
        if ($foundSeat > 0) {
            $vacatedSeat = (int) $foundSeat;
        }
    }
    if ($vacatedSeat > 0) {
        room_seat_notify_vacated($room_id, $user_ref, $vacatedSeat, 'left_room');
    }

    if (is_file(__DIR__ . '/mic_invite_helpers.php')) {
        require_once __DIR__ . '/mic_invite_helpers.php';
        if (function_exists('mic_invite_cancel_for_user')) {
            mic_invite_cancel_for_user($conn, $room_id, $user_ref, 'left_room');
        }
    }

    $deleteSql = "DELETE FROM room_participants WHERE room_id = ? AND user_id IN ($placeholders)";
    $delete_stmt = $conn->prepare($deleteSql);
    if (!$delete_stmt) {
        throw new Exception('Failed to prepare leave statement');
    }
    $delete_stmt->bind_param($types, ...array_merge([$room_id], $user_ids));

    if ($delete_stmt->execute()) {
        $delete_stmt->close();

        $update_room_stmt = $conn->prepare('
            UPDATE rooms
            SET participant_count = (
                SELECT COUNT(*) FROM room_participants WHERE room_id = ?
            ),
            updated_at = NOW()
            WHERE id = ?
        ');
        if ($update_room_stmt) {
            $update_room_stmt->bind_param('ii', $room_id, $room_id);
            $update_room_stmt->execute();
            $update_room_stmt->close();
        }

        api_cache_room_seat_bust($room_id);
        if (function_exists('api_cache_rooms_bust')) {
            api_cache_rooms_bust();
        }

        $response = [
            'status' => 'success',
            'message' => 'Successfully left the room',
            'data' => [
                'user_id' => $user_ref,
                'room_id' => $room_id,
                'seat_vacated' => ($vacatedSeat > 0),
                'seat_number' => $vacatedSeat,
                'left_at' => date('Y-m-d H:i:s'),
            ],
        ];
        echo json_encode($response);

        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }

        if (!function_exists('ws_push_seats')) {
            @require_once __DIR__ . '/websocket_push_helper.php';
        }
        if (function_exists('ws_push_seats')) {
            if ($vacatedSeat > 0) {
                // Also push full seats snapshot so all clients update seat grid
                ws_push_seats('seats:update', ['room_id' => $room_id, 'seat_number' => $vacatedSeat, 'user_id' => $user_ref, 'seat_vacated' => true], $room_id);
                ws_push_seats('seat:vacated', ['room_id' => $room_id, 'seat_number' => $vacatedSeat, 'user_id' => $user_ref, 'reason' => 'left_room'], $room_id);
            }
            ws_push_seats('user:left', [
                'room_id' => $room_id,
                'user_id' => $user_ref,
                'reason' => 'left_room',
                'seat_preserved' => false,
                'seat_vacated' => ($vacatedSeat > 0),
                'seat_number' => $vacatedSeat,
            ], $room_id);
        }
        require_once __DIR__ . '/user_room_presence_helper.php';
        user_room_presence_clear($conn, $user_ref, true);

        if (is_file(__DIR__ . '/livekit_config_helper.php')) {
            require_once __DIR__ . '/livekit_config_helper.php';
            if (function_exists('livekit_load_credentials') && function_exists('livekit_remove_participant')) {
                $lkCreds = livekit_load_credentials();
                if (!empty($lkCreds['api_secret'])) {
                    livekit_remove_participant(
                        $lkCreds,
                        livekit_room_name($room_id),
                        livekit_participant_identity($user_ref)
                    );
                }
            }
        }
    } else {
        echo json_encode([
            'status' => 'error',
            'message' => 'Failed to leave room',
        ]);
    }
} catch (Exception $e) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Database error: ' . $e->getMessage(),
    ]);
}
