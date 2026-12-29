<?php
/**
 * SEAT LOCK & INVITE API
 * - Seat lock: Room owner/creator can lock a seat so no one can self-apply for that seat.
 * - Invite to seat: Room owner can invite any user to join a specific seat; the user joins that seat.
 *
 * BASE URL: https://swanstarvoice.online/seat_lock_and_invite_api.php
 *
 * POST PARAMETERS:
 *
 * 1. lock_seat (room owner/admin)
 *    - action: "lock_seat"
 *    - room_id, seat_number, user_id (owner or room admin)
 *
 * 2. unlock_seat (room owner/admin)
 *    - action: "unlock_seat"
 *    - room_id: (int) Room ID
 *    - seat_number: (int) Seat number 1-20
 *    - user_id: (int) Room owner/creator user ID
 *
 * 3. invite_to_seat (room owner only) — immediate assign to a specific seat_number
 * 4. invite_to_mic (owner/admin) — 15s popup; seat assigned only on accept
 *    - action: "invite_to_mic"
 *    - room_id, inviter_user_id, invited_user_id  (NO seat_number)
 * 5. accept_mic_invite — invitee; server occupies lowest empty unlocked seat
 *    - action, room_id, user_id, invite_id
 * 6. decline_mic_invite — invitee; no seat change
 *    - action, room_id, user_id, invite_id
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

include 'config.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/diamond_return_helper.php';
require_once __DIR__ . '/room_moderation_helpers.php';
require_once __DIR__ . '/room_seat_switch_helper.php';
require_once __DIR__ . '/room_country_helper.php';
require_once __DIR__ . '/room_mic_seat_helpers.php';
require_once __DIR__ . '/websocket_push_helper.php';
require_once __DIR__ . '/mic_invite_helpers.php';
require_once __DIR__ . '/room_seat_lock_helper.php';

room_mic_ensure_schema($conn);
if (!function_exists('room_seats_ensure_columns')) {
    require_once __DIR__ . '/room_seats_schema.php';
}
room_seats_ensure_columns($conn);

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$rawInput = @file_get_contents('php://input');
$jsonInput = [];
if (is_string($rawInput) && $rawInput !== '') {
    $decoded = json_decode($rawInput, true);
    if (is_array($decoded)) {
        $jsonInput = $decoded;
    }
}
$req = array_merge($_GET, $_POST, $jsonInput);

$action = trim((string) ($req['action'] ?? ''));
$room_id = isset($req['room_id']) ? intval($req['room_id']) : 0;
$seat_number = isset($req['seat_number']) ? intval($req['seat_number']) : 0;
$user_id = isset($req['user_id']) ? $req['user_id'] : 0;
$invited_user_id = isset($req['invited_user_id']) ? $req['invited_user_id'] : 0;
$inviter_user_id = isset($req['inviter_user_id']) ? $req['inviter_user_id'] : 0;
$invite_id = trim((string) ($req['invite_id'] ?? ''));
$user_id_int = function_exists('unique_id_resolve_user_id')
    ? (int) unique_id_resolve_user_id($conn, $user_id)
    : (int) $user_id;
$invited_user_id_int = function_exists('unique_id_resolve_user_id')
    ? (int) unique_id_resolve_user_id($conn, $invited_user_id)
    : (int) $invited_user_id;
$inviter_user_id_int = function_exists('unique_id_resolve_user_id')
    ? (int) unique_id_resolve_user_id($conn, $inviter_user_id)
    : (int) $inviter_user_id;

$micInviteActions = ['invite_to_mic', 'accept_mic_invite', 'decline_mic_invite'];

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    http_response_code(405);
    echo json_encode([
        "status" => "error",
        "message" => "Method not allowed. Use POST."
    ]);
    exit;
}

if (empty($action) || $room_id <= 0) {
    echo json_encode([
        "status" => "error",
        "message" => "Missing required: action, room_id"
    ]);
    exit;
}

$roomMaxSeats = room_mic_get_room_max_seats($conn, $room_id);
if (!in_array($action, $micInviteActions, true) && ($seat_number < 1 || $seat_number > $roomMaxSeats)) {
    echo json_encode([
        "status" => "error",
        "message" => "seat_number must be between 1 and {$roomMaxSeats}"
    ]);
    exit;
}

/**
 * Verify that $owner_id is the room creator (room owner).
 */
function isRoomOwner($conn, $room_id, $owner_id) {
    $stmt = $conn->prepare("SELECT id FROM rooms WHERE id = ? AND creator_id = ?");
    $stmt->bind_param("ii", $room_id, $owner_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $ok = $result->num_rows > 0;
    $stmt->close();
    return $ok;
}

/**
 * Ensure room_seats row exists and return current row; optionally ensure is_locked column exists.
 */
function getSeatRow($conn, $room_id, $seat_number) {
    $stmt = $conn->prepare("
        SELECT id, room_id, seat_number, is_occupied, is_reserved, user_id, updated_at
        FROM room_seats
        WHERE room_id = ? AND seat_number = ?
    ");
    $stmt->bind_param("ii", $room_id, $seat_number);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->num_rows > 0 ? $result->fetch_assoc() : null;
    $stmt->close();
    return $row;
}

try {
    switch ($action) {
        case 'lock_seat':
            if ($user_id_int <= 0) {
                echo json_encode([
                    "status" => "error",
                    "message" => "user_id is required for lock_seat"
                ]);
                exit;
            }
            $result = room_seat_lock_seat($conn, $room_id, $seat_number, $user_id_int);
            echo json_encode([
                "status" => $result['ok'] ? "success" : "error",
                "message" => $result['message'] ?? ($result['ok'] ? 'Seat locked' : 'Lock failed'),
                "data" => $result['data'] ?? null,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            break;

        case 'unlock_seat':
            if ($user_id_int <= 0) {
                echo json_encode([
                    "status" => "error",
                    "message" => "user_id is required for unlock_seat"
                ]);
                exit;
            }
            $result = room_seat_unlock_seat($conn, $room_id, $seat_number, $user_id_int);
            echo json_encode([
                "status" => $result['ok'] ? "success" : "error",
                "message" => $result['message'] ?? ($result['ok'] ? 'Seat unlocked' : 'Unlock failed'),
                "data" => $result['data'] ?? null,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            break;

        case 'invite_to_seat':
            if ($invited_user_id <= 0 || $inviter_user_id <= 0) {
                echo json_encode([
                    "status" => "error",
                    "message" => "invited_user_id and inviter_user_id are required for invite_to_seat"
                ]);
                exit;
            }
            if (!isRoomOwner($conn, $room_id, $inviter_user_id)) {
                echo json_encode([
                    "status" => "error",
                    "message" => "Only the room owner/creator can invite users to a seat"
                ]);
                exit;
            }
            $invitee_check = $conn->prepare("SELECT id FROM users WHERE id = ?");
            $invitee_check->bind_param("i", $invited_user_id);
            $invitee_check->execute();
            if ($invitee_check->get_result()->num_rows === 0) {
                $invitee_check->close();
                echo json_encode([
                    "status" => "error",
                    "message" => "Invited user not found"
                ]);
                exit;
            }
            $invitee_check->close();

            $countryDeny = room_join_country_deny_payload($conn, $invited_user_id, $room_id);
            if ($countryDeny !== null) {
                echo json_encode($countryDeny);
                exit;
            }

            $seat = getSeatRow($conn, $room_id, $seat_number);
            if (!$seat) {
                echo json_encode([
                    "status" => "error",
                    "message" => "Seat not found. Initialize room seats first."
                ]);
                exit;
            }
            if ($seat['is_occupied'] && (int)$seat['user_id'] !== (int)$invited_user_id) {
                echo json_encode([
                    "status" => "error",
                    "message" => "Seat is already occupied by another user"
                ]);
                exit;
            }

            $conn->begin_transaction();
            try {
                $update_seat = $conn->prepare("
                    UPDATE room_seats
                    SET user_id = ?, is_occupied = 1, updated_at = NOW()
                    WHERE room_id = ? AND seat_number = ?
                ");
                $update_seat->bind_param("iii", $invited_user_id, $room_id, $seat_number);
                $update_seat->execute();
                $update_seat->close();

                $participant_check = $conn->prepare("SELECT id FROM room_participants WHERE room_id = ? AND user_id = ?");
                $participant_check->bind_param("ii", $room_id, $invited_user_id);
                $participant_check->execute();
                if ($participant_check->get_result()->num_rows === 0) {
                    $participant_check->close();
                    $is_host = 0;
                    $insert_part = $conn->prepare("INSERT INTO room_participants (room_id, user_id, is_host, joined_at) VALUES (?, ?, ?, NOW())");
                    $insert_part->bind_param("iii", $room_id, $invited_user_id, $is_host);
                    $insert_part->execute();
                    $insert_part->close();
                } else {
                    $participant_check->close();
                }

                $conn->commit();
            } catch (Exception $e) {
                $conn->rollback();
                throw $e;
            }

            echo json_encode([
                "status" => "success",
                "message" => "User invited and assigned to seat successfully.",
                "data" => [
                    "room_id" => $room_id,
                    "seat_number" => $seat_number,
                    "invited_user_id" => $invited_user_id,
                    "inviter_user_id" => $inviter_user_id,
                    "joined_at" => date('Y-m-d H:i:s')
                ]
            ]);
            break;

        case 'invite_to_mic':
            if ($invited_user_id <= 0 || $inviter_user_id <= 0) {
                echo json_encode([
                    "status" => "error",
                    "code" => "forbidden",
                    "message" => "invited_user_id and inviter_user_id are required"
                ]);
                exit;
            }
            $result = mic_invite_send($conn, $room_id, $inviter_user_id, $invited_user_id);
            if (empty($result['ok'])) {
                echo json_encode([
                    "status" => "error",
                    "code" => $result['code'] ?? "forbidden",
                    "message" => $result['message'] ?? "Invite failed"
                ]);
                exit;
            }
            echo json_encode([
                "status" => "success",
                "message" => "Mic invite sent",
                "data" => $result['data']
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            break;

        case 'accept_mic_invite':
            if ($user_id <= 0 || $invite_id === '') {
                echo json_encode([
                    "status" => "error",
                    "code" => "forbidden",
                    "message" => "user_id and invite_id are required"
                ]);
                exit;
            }
            $result = mic_invite_accept($conn, $room_id, $user_id, $invite_id);
            if (empty($result['ok'])) {
                echo json_encode([
                    "status" => "error",
                    "code" => $result['code'] ?? "forbidden",
                    "message" => $result['message'] ?? "Accept failed"
                ]);
                exit;
            }
            echo json_encode([
                "status" => "success",
                "message" => "Mic invite accepted",
                "data" => $result['data']
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            break;

        case 'decline_mic_invite':
            if ($user_id <= 0 || $invite_id === '') {
                echo json_encode([
                    "status" => "error",
                    "code" => "forbidden",
                    "message" => "user_id and invite_id are required"
                ]);
                exit;
            }
            $result = mic_invite_decline($conn, $room_id, $user_id, $invite_id);
            if (empty($result['ok'])) {
                echo json_encode([
                    "status" => "error",
                    "code" => $result['code'] ?? "forbidden",
                    "message" => $result['message'] ?? "Decline failed"
                ]);
                exit;
            }
            echo json_encode([
                "status" => "success",
                "message" => "Mic invite declined",
                "data" => $result['data']
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            break;

        default:
            echo json_encode([
                "status" => "error",
                "message" => "Invalid action. Use: lock_seat, unlock_seat, invite_to_seat, invite_to_mic, accept_mic_invite, decline_mic_invite"
            ]);
    }
} catch (Exception $e) {
    if (isset($conn) && $conn->ping()) {
        $conn->rollback();
    }
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Server error: " . $e->getMessage()
    ]);
}
