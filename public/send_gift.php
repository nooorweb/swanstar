<?php
/**
 * SEND GIFT API
 * Allows users to send gifts to other users (seat-based or general)
 * Endpoint: send_gift.php
 * Method: POST
 * Parameters: sender_id, receiver_id, gift_id, [room_id, seat_number]
 * 
 * @author Saad Developer
 */

include 'config.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/diamond_return_helper.php';
require_once __DIR__ . '/user_wallet_helper.php';
require_once __DIR__ . '/room_seat_switch_helper.php';
require_once __DIR__ . '/wallet_auth_helper.php';
header('Content-Type: application/json');

// ── Gift Send Kill Switch (set from Admin → Gift Send Settings) ──────────────
$_gs_row = $conn->query("SELECT setting_value FROM app_settings WHERE setting_key = 'gift_send_enabled' LIMIT 1");
$_gs_val = $_gs_row ? $_gs_row->fetch_row() : null;
$_gift_enabled = ($_gs_val === null || (string)($_gs_val[0] ?? '1') === '1');
if (!$_gift_enabled) {
    $_gs_msg_row = $conn->query("SELECT setting_value FROM app_settings WHERE setting_key = 'gift_send_disabled_message' LIMIT 1");
    $_gs_msg = $_gs_msg_row ? ($_gs_msg_row->fetch_row()[0] ?? null) : null;
    echo json_encode([
        'status'  => 'error',
        'code'    => 'maintenance',
        'message' => $_gs_msg ?: '🚧 Gift sending is temporarily disabled. Please try again later.',
    ]);
    exit;
}
// ─────────────────────────────────────────────────────────────────────────────

// Accept JSON body (Flutter) or form POST
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = [];
}

$mergedReq = array_merge($_GET, $_POST, $input);

// Resolve gift_id, room_id, seat_number, quantity
$gift_id = isset($mergedReq['gift_id']) ? intval($mergedReq['gift_id']) : 0;
$room_id = isset($mergedReq['room_id']) ? intval($mergedReq['room_id']) : null;
$seat_number = isset($mergedReq['seat_number']) ? intval($mergedReq['seat_number']) : null;
$quantity = max(1, intval($mergedReq['quantity'] ?? 1));

// Resolve sender_id from multiple common aliases
$senderRaw = $mergedReq['sender_id'] ?? $mergedReq['senderId'] ?? $mergedReq['user_id'] ?? $mergedReq['userId'] ?? $mergedReq['from_user_id'] ?? 0;
$sender_id = gift_resolve_user_id($conn, $senderRaw);

// Resolve receiver_id from multiple common aliases
$receiverRaw = $mergedReq['receiver_id'] ?? $mergedReq['receiverId'] ?? $mergedReq['to_user_id'] ?? $mergedReq['toUserId'] ?? $mergedReq['target_user_id'] ?? 0;
$receiver_id = gift_resolve_user_id($conn, $receiverRaw);

// Seat fallback: If receiver was not sent or resolved, check if a seated user is on that room seat
$room_id_i = (int) ($room_id ?? 0);
$seat_i = (int) ($seat_number ?? 0);
if ($receiver_id <= 0 && $room_id_i > 0 && $seat_i > 0) {
    $seatStmt = $conn->prepare(
        'SELECT user_id FROM room_seats WHERE room_id = ? AND seat_number = ? AND COALESCE(is_occupied, 0) <> 0 LIMIT 1'
    );
    if ($seatStmt) {
        $seatStmt->bind_param('ii', $room_id_i, $seat_i);
        $seatStmt->execute();
        $srow = $seatStmt->get_result()->fetch_assoc();
        $seatStmt->close();
        if (!empty($srow['user_id'])) {
            $receiver_id = gift_resolve_user_id($conn, $srow['user_id']);
        }
    }
}

// 1. Missing required fields check
if ($gift_id <= 0 || (empty($senderRaw) && $sender_id <= 0)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Missing required fields: sender_id, receiver_id, gift_id"
    ]);
    exit;
}

if ($receiver_id <= 0 && empty($receiverRaw) && ($room_id_i <= 0 || $seat_i <= 0)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Missing required fields: sender_id, receiver_id, gift_id"
    ]);
    exit;
}

// 2. Unresolvable user check
if ($sender_id <= 0 || $receiver_id <= 0) {
    $which = [];
    if ($sender_id <= 0) {
        $which[] = 'sender';
    }
    if ($receiver_id <= 0) {
        $which[] = 'receiver';
    }
    echo json_encode([
        "status" => "error",
        "message" => "Sender or receiver user not found (" . implode(',', $which) . ")"
    ]);
    exit;
}

require_once __DIR__ . '/user_exchange_helper.php';
$is_internal = false;
if (isset($input['internal_secret']) && $input['internal_secret'] === 'INTERNAL_WS_SERVER_SECRET_987654') {
    $is_internal = true;
}

if (!$is_internal) {
    user_feature_block_exit_if($conn, $sender_id, 'wallet');
    wallet_require_user_owner($conn, $sender_id, is_array($input) ? $input : $_POST);
}

$isSelfGift = ($sender_id === $receiver_id);

try {
    // ✅ Start transaction
    $conn->begin_transaction();
    
    // ✅ Get gift details
    $gift_stmt = $conn->prepare("SELECT * FROM gifts WHERE id = ? AND is_active = 1");
    $gift_stmt->bind_param("i", $gift_id);
    $gift_stmt->execute();
    $gift_result = $gift_stmt->get_result();
    
    if ($gift_result->num_rows === 0) {
        $conn->rollback();
        echo json_encode([
            "status" => "error", 
            "message" => "Gift not found or inactive"
        ]);
        exit;
    }
    
    $gift = $gift_result->fetch_assoc();

    // Lucky gifts MUST go through lucky_gift_api (stake + win net once).
    // Never run the normal gift deduct path here — that caused "deduct only"
    // (no spin/win) and could double-charge if the app also called the spin API.
    if (strtolower((string) ($gift['category'] ?? '')) === 'lucky') {
        require_once __DIR__ . '/lucky_gift_helpers.php';
        $conn->rollback();
        if (!lucky_gift_is_enabled($conn)) {
            echo json_encode([
                'status' => 'error',
                'code' => 'lucky_gift_disabled',
                'message' => lucky_gift_disabled_message($conn),
            ]);
            exit;
        }

        $quantity = max(1, (int) ($input['quantity'] ?? $_POST['quantity'] ?? 1));
        $mode = trim((string) ($input['mode'] ?? $_POST['mode'] ?? 'normal'));
        if ($mode === '') {
            $mode = 'normal';
        }

        $postFields = http_build_query([
            'sender_id' => $sender_id,
            'receiver_id' => $receiver_id,
            'gift_price' => (float) ($gift['gift_price'] ?? 0),
            'quantity' => $quantity,
            'mode' => $mode,
            'room_id' => $room_id ?? '',
            'gift_id' => $gift_id,
            'seat_number' => (int) ($seat_number ?? 0),
        ]);

        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        $host = preg_replace('/:\\d+$/', '', $host);
        if ($host === '' || strpos($host, '127.') !== false || $host === 'localhost') {
            $base = trim((string) (getenv('APP_BASE_URL') ?: ''));
            $parsed = $base !== '' ? parse_url($base, PHP_URL_HOST) : null;
            $host = (is_string($parsed) && $parsed !== '') ? $parsed : 'swanstarvoice.online';
        }

        $headers = [
            "Host: {$host}",
            'Content-Type: application/x-www-form-urlencoded',
        ];
        // Seat/gifts WS already authenticated the sender; skip bearer on internal forward.
        if ($is_internal) {
            $headers[] = 'X-Lucky-Gift-Skip-Push: 1';
        } else {
            $auth = '';
            if (!empty($_SERVER['HTTP_AUTHORIZATION'])) {
                $auth = (string) $_SERVER['HTTP_AUTHORIZATION'];
            } elseif (!empty($input['api_token']) || !empty($input['token']) || !empty($input['login_token'])) {
                $tok = (string) ($input['api_token'] ?? $input['token'] ?? $input['login_token']);
                $auth = 'Bearer ' . $tok;
            }
            if ($auth !== '') {
                $headers[] = 'Authorization: ' . $auth;
            }
        }

        $url = 'https://' . $host . '/lucky_gift_api.php';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $postFields,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_RESOLVE => ["{$host}:443:127.0.0.1"],
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 12,
        ]);
        $raw = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($raw === false || $httpCode < 200 || $httpCode >= 300) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Lucky gift spin failed: ' . ($curlErr !== '' ? $curlErr : "HTTP {$httpCode}"),
            ]);
            exit;
        }

        $body = json_decode((string) $raw, true);
        if (!is_array($body)) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Invalid lucky gift response',
            ]);
            exit;
        }

        // When seat WS forwarded with Skip-Push, mirror gift FX to the room here.
        if (
            $is_internal
            && ($body['status'] ?? '') === 'success'
            && !empty($room_id)
            && is_array($body['data'] ?? null)
        ) {
            try {
                require_once __DIR__ . '/gift_broadcast_helper.php';
                require_once __DIR__ . '/websocket_push_helper.php';
                $spinData = $body['data'];
                $spinData['gift_id'] = (int) ($gift['id'] ?? $gift_id);
                $spinData['gift_name'] = $gift['gift_name'] ?? ($spinData['gift_name'] ?? 'Lucky Gift');
                $spinData['gift_image'] = $gift['gift_image'] ?? ($spinData['gift_image'] ?? '');
                $spinData['is_lucky'] = true;
                $spinData['sender_id'] = $sender_id;
                $spinData['receiver_id'] = $receiver_id;
                $roomIdPush = (int) $room_id;
                $spinData['room_id'] = $roomIdPush;
                if (empty($spinData['spin_id'])) {
                    $spinData['spin_id'] = 'lucky_' . time() . '_' . $sender_id . '_' . mt_rand(1000, 9999);
                } else {
                    $spinData['spin_id'] = (string) $spinData['spin_id'];
                }
                $spinData = gift_broadcast_enrich_payload($conn, $spinData, (int) $sender_id, (int) $receiver_id);
                $giftSent = gift_broadcast_ws_envelope('gift:sent', $spinData);
                $luckySpin = gift_broadcast_ws_envelope('lucky_gift:spin', $spinData);
                $luckyResult = gift_broadcast_ws_envelope('lucky_gift:result', $spinData);
                $seatEvents = [];
                if ($giftSent) {
                    $seatEvents[] = array_merge($giftSent, ['event' => $giftSent['event'], 'data' => $giftSent['data'] ?? $giftSent, 'room_id' => $roomIdPush]);
                }
                if ($luckySpin) {
                    $seatEvents[] = array_merge($luckySpin, ['event' => $luckySpin['event'], 'data' => $luckySpin['data'] ?? $luckySpin, 'room_id' => $roomIdPush]);
                }
                if ($luckyResult) {
                    $seatEvents[] = array_merge($luckyResult, ['event' => $luckyResult['event'], 'data' => $luckyResult['data'] ?? $luckyResult, 'room_id' => $roomIdPush]);
                }
                if ($seatEvents !== [] && function_exists('ws_push_room_gift_fx')) {
                    ws_push_room_gift_fx($seatEvents, $roomIdPush);
                }
            } catch (Throwable $e) {
                // broadcast must never hide a successful spin
            }
        }

        echo json_encode($body);
        exit;
    }

    $unit_gift_price = (float) $gift['gift_price'];
    $gift_price = (float) ($unit_gift_price * $quantity);
    $coin_type = strtolower(trim((string) ($gift['coin_type'] ?? 'gold')));
    if ($coin_type !== 'diamond') {
        $coin_type = 'gold';
    }
    
    // ✅ Check if both users are seated (match users.id OR unique_user_id on the seat)
    if (!empty($room_id)) {
        $senderSeatRow = room_seat_find_user_seat_row($conn, (int) $room_id, (int) $sender_id);
        $receiverSeatRow = room_seat_find_user_seat_row($conn, (int) $room_id, (int) $receiver_id);

        $sender_seat = $senderSeatRow['seat_number'] ?? null;
        $receiver_seat = $receiverSeatRow['seat_number'] ?? null;
    }

    // Heal wallet from users.gold_coins before lock/deduct (avoids empty user_coins row blocking gifts)
    user_wallet_live_balances($conn, (int) $sender_id);
    
    // ✅ Check if sender has sufficient coins
    $sender_coins_stmt = $conn->prepare("
        SELECT gold_coins, diamond_coins FROM user_coins WHERE user_id = ? FOR UPDATE
    ");
    $sender_coins_stmt->bind_param("i", $sender_id);
    $sender_coins_stmt->execute();
    $sender_coins_result = $sender_coins_stmt->get_result();
    
    if ($sender_coins_result->num_rows === 0) {
        $conn->rollback();
        echo json_encode([
            "status" => "error", 
            "message" => "Sender coins account not found"
        ]);
        exit;
    }
    
    $sender_coins = $sender_coins_result->fetch_assoc();
    $sender_coins_stmt->close();
    
    if ($coin_type === 'gold' && (float) $sender_coins['gold_coins'] < $gift_price) {
        $conn->rollback();
        echo json_encode([
            "status" => "error", 
            "message" => "Insufficient gold coins balance"
        ]);
        exit;
    }
    
    if ($coin_type === 'diamond' && (float) $sender_coins['diamond_coins'] < $gift_price) {
        $conn->rollback();
        echo json_encode([
            "status" => "error", 
            "message" => "Insufficient diamond coins balance"
        ]);
        exit;
    }
    
    // ✅ Get or create receiver coins account (self-gift already locked above)
    if (!$isSelfGift) {
        $receiver_coins_stmt = $conn->prepare("SELECT * FROM user_coins WHERE user_id = ? FOR UPDATE");
        $receiver_coins_stmt->bind_param("i", $receiver_id);
        $receiver_coins_stmt->execute();
        $receiver_coins_result = $receiver_coins_stmt->get_result();

        if ($receiver_coins_result->num_rows === 0) {
            $create_receiver = $conn->prepare("
                INSERT INTO user_coins (user_id, gold_coins, diamond_coins) 
                VALUES (?, 0.00, 0.00)
            ");
            $create_receiver->bind_param("i", $receiver_id);
            $create_receiver->execute();
            $create_receiver->close();
        }
        $receiver_coins_stmt->close();
    }
    
    // ✅ Update sender's coins (deduct)
    if ($coin_type === 'gold') {
        $update_sender = $conn->prepare("
            UPDATE user_coins 
            SET gold_coins = gold_coins - ?, updated_at = NOW() 
            WHERE user_id = ?
        ");
    } else {
        $update_sender = $conn->prepare("
            UPDATE user_coins 
            SET diamond_coins = diamond_coins - ?, updated_at = NOW() 
            WHERE user_id = ?
        ");
    }
    $update_sender->bind_param("di", $gift_price, $sender_id);
    if (!$update_sender->execute() || $update_sender->affected_rows < 1) {
        $conn->rollback();
        echo json_encode([
            'status' => 'error',
            'message' => 'Failed to deduct coins from sender',
        ]);
        exit;
    }
    $update_sender->close();

    if ($coin_type === 'gold') {
        // Re-read after deduct (not snapshot math) so concurrent lucky net changes
        // cannot leave users.gold_coins above the real wallet.
        user_wallet_sync_users_gold_from_coins($conn, (int) $sender_id);
    }

    // Receiver ALWAYS gets diamonds (gift value) on users.id wallet
    $receiver_diamonds = floatval($gift_price);
    if (!user_wallet_credit_diamonds($conn, $receiver_id, $receiver_diamonds)) {
        $conn->rollback();
        echo json_encode([
            'status' => 'error',
            'message' => 'Failed to credit diamonds to receiver',
        ]);
        exit;
    }

    // ✅ Policy: DIAMOND_RETURN_GOLD_RATE of received diamonds → gold (wallet) coins
    $gold_return_bonus = apply_diamond_return_gold_bonus($conn, $receiver_id, $receiver_diamonds, 'send_gift');
    $gold_return_rate_label = get_diamond_return_gold_rate_label($conn);
    
    $transaction_stmt = $conn->prepare("
        INSERT INTO gift_transactions 
        (sender_id, receiver_id, gift_id, gift_price, coin_type, room_id, seat_number, quantity, created_at) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    $logged_unit_price = (float) ($unit_gift_price ?? $gift_price);
    $transaction_stmt->bind_param("iiidsiii", $sender_id, $receiver_id, $gift_id, $logged_unit_price, $coin_type, $room_id, $seat_number, $quantity);
    $transaction_stmt->execute();
    
    $transaction_id = $transaction_stmt->insert_id;
    $transaction_stmt->close();
    
    // ✅ Record gift message in room (if room_id provided)
    if (!empty($room_id)) {
        $gift_message = $conn->prepare("
            INSERT INTO room_messages (room_id, user_id, message) 
            VALUES (?, ?, ?)
        ");
        
        // Get usernames for the message
        $get_names = $conn->prepare("
            SELECT 
                (SELECT username FROM users WHERE id = ?) as sender_name,
                (SELECT username FROM users WHERE id = ?) as receiver_name
        ");
        $get_names->bind_param("ii", $sender_id, $receiver_id);
        $get_names->execute();
        $names_result = $get_names->get_result();
        $names = $names_result->fetch_assoc();
        $get_names->close();
        
        $qtyLabel = $quantity > 1 ? (" ×" . $quantity) : "";
        $gift_message_text = "🎁 " . ($names['sender_name'] ?? 'User') . " sent a " . $gift['gift_name'] . $qtyLabel . " gift to " . ($names['receiver_name'] ?? 'User') . "!";
        $gift_message->bind_param("iis", $room_id, $sender_id, $gift_message_text);
        $gift_message->execute();
        $gift_message->close();
    }

    // ✅ Seat receiving counter (coins received on seat — same as WebSocket / Seat-Based API)
    $receiver_receiving_value = 0.0;
    if (!empty($room_id)) {
        require_once __DIR__ . '/room_seat_switch_helper.php';
        $recvIds = room_seat_user_id_candidates($conn, (int) $receiver_id);
        if ($recvIds === []) {
            $recvIds = [(int) $receiver_id];
        }
        $placeholders = implode(',', array_fill(0, count($recvIds), '?'));
        $upSql = "UPDATE room_seats SET receiving_value = COALESCE(receiving_value, 0) + ? WHERE room_id = ? AND COALESCE(is_occupied, 0) <> 0 AND user_id IN ($placeholders)";
        $up_receiving = $conn->prepare($upSql);
        if ($up_receiving) {
            $types = 'di' . str_repeat('i', count($recvIds));
            mysqli_stmt_bind($up_receiving, $types, array_merge([(float) $receiver_diamonds, (int) $room_id], $recvIds));
            $up_receiving->execute();
        }
        $getSql = "SELECT COALESCE(receiving_value, 0) AS receiving_value FROM room_seats WHERE room_id = ? AND COALESCE(is_occupied, 0) <> 0 AND user_id IN ($placeholders) LIMIT 1";
        $get_receiving = $conn->prepare($getSql);
        if ($get_receiving) {
            $types = 'i' . str_repeat('i', count($recvIds));
            mysqli_stmt_bind($get_receiving, $types, array_merge([(int) $room_id], $recvIds));
            $get_receiving->execute();
            $receiving_row = $get_receiving->get_result()->fetch_assoc();
            if ($receiving_row) {
                $receiver_receiving_value = (float) $receiving_row['receiving_value'];
            }
        }
    }
    
    // ✅ Commit transaction
    $conn->commit();

    try {
        require_once __DIR__ . '/family_helper.php';
        family_record_gift_progress(
            $conn,
            (int) $sender_id,
            (int) $receiver_id,
            (int) $gift_id,
            (float) $gift_price,
            (int) $transaction_id,
            $room_id ? (int) $room_id : null
        );
    } catch (Throwable $e) {
        // Family ranking must never block gift send
    }

    $cpGiftFlow = null;
    try {
        require_once __DIR__ . '/cp_gift_flow_helper.php';
        if (cp_gift_is_eligible_gift($conn, (int) $gift_id)) {
            $cpGiftFlow = cp_gift_on_gift_sent(
                $conn,
                (int) $sender_id,
                (int) $receiver_id,
                (int) $gift_id,
                (int) $transaction_id,
                null
            );
        }
    } catch (Throwable $e) {
        error_log('send_gift cp flow: ' . $e->getMessage());
    }
    
    // ✅ Get updated balances
    $updated_sender = $conn->prepare("SELECT * FROM user_coins WHERE user_id = ?");
    $updated_sender->bind_param("i", $sender_id);
    $updated_sender->execute();
    $sender_balance = $updated_sender->get_result()->fetch_assoc();

    $updated_receiver = $conn->prepare("SELECT * FROM user_coins WHERE user_id = ?");
    $updated_receiver->bind_param("i", $receiver_id);
    $updated_receiver->execute();
    $receiver_balance = $updated_receiver->get_result()->fetch_assoc();
    
    try {
        require_once __DIR__ . '/realtime_events.php';
        require_once __DIR__ . '/room_effects_helpers.php';
        require_once __DIR__ . '/gift_broadcast_helper.php';
        $giftNotify = [
            'transaction_id' => $transaction_id,
            'spin_id' => (string) $transaction_id,
            'sender_id' => $sender_id,
            'receiver_id' => $receiver_id,
            'receiver_user_id' => $receiver_id,
            'to_user_id' => $receiver_id,
            'gift_id' => $gift_id,
            'gift_category' => strtolower((string) ($gift['category'] ?? '')),
            'category' => strtolower((string) ($gift['category'] ?? '')),
            'gift_image' => $gift['gift_image'] ?? '',
            'gift_svg' => $gift['gift_svg'] ?? ($gift['gift_animation'] ?? ($gift['animation_file'] ?? '')),
            'gift_animation' => $gift['gift_animation'] ?? ($gift['gift_svg'] ?? ($gift['animation_file'] ?? '')),
            'animation_file' => $gift['gift_animation'] ?? ($gift['gift_svg'] ?? ($gift['animation_file'] ?? '')),
            'gift_price' => (float) ($unit_gift_price ?? $gift_price),
            'unit_price' => (float) ($unit_gift_price ?? $gift_price),
            'gift_value' => (float) $gift_price,
            'total_price' => (float) $gift_price,
            'quantity' => $quantity,
            'combo_count' => $quantity,
            'coin_type' => $coin_type,
            'room_id' => $room_id,
            'seat_number' => $seat_number,
            'win_coins' => 0,
            'diamonds_received' => (int) round((float) $receiver_diamonds),
            'receiver_coins' => (int) round((float) $receiver_diamonds),
            'receiver_received_coins' => (int) round((float) $receiver_diamonds),
            'reward_amount' => strtolower((string) ($gift['category'] ?? '')) === 'lucky' ? (int) round((float) $receiver_diamonds) : 0,
            'sending_value' => (int) round((float) $receiver_receiving_value),
            'receiving_value' => (int) round((float) $receiver_receiving_value),
            'is_lucky' => strtolower((string) ($gift['category'] ?? '')) === 'lucky',
            'is_win' => 0,
            'multiplier' => 0,
            'receiver_received_coin_type' => 'diamond',
            'sender_paid_coin_type' => ($coin_type === 'diamond' ? 'diamond' : 'gold'),
            'timestamp' => date('Y-m-d H:i:s'),
        ];
        $giftNotify = gift_broadcast_enrich_payload($conn, $giftNotify, (int) $sender_id, (int) $receiver_id);
        if ($room_id > 0) {
            $giftNotify = room_effects_apply_gift_broadcast($conn, (int) $room_id, $giftNotify);
        }
        // WS broadcast happens in background after fastcgi_finish_request (see below)
        require_once __DIR__ . '/websocket_push_helper.php';
        $roomIdPush = (int) ($room_id ?? 0);
    } catch (Throwable $e) {
        // ignore
    }

    // PK Mode: credit RECEIVER coins to gift room side (totals go up on receive)
    try {
        if (!empty($room_id) && is_file(__DIR__ . '/pk_mode_helpers.php')) {
            require_once __DIR__ . '/pk_mode_helpers.php';
            if (function_exists('pk_mode_credit_sender')) {
                $pkCoins = (float) ($receiver_diamonds ?? $gift_price);
                if ($pkCoins > 0) {
                    pk_mode_credit_sender($conn, (int) $room_id, (int) $sender_id, $pkCoins, max(1, (int) $quantity));
                }
            }
        }
    } catch (Throwable $e) {
        // never block gift send
    }

    // Room weekly level: diamond income from room gifts (HTTP path — app uses send_gift.php)
    try {
        if (!empty($room_id) && (float) $gift_price > 0) {
            require_once __DIR__ . '/room_weekly_level_helper.php';
            rwl_add_gift_progress($conn, (int) $room_id, (float) $gift_price, (int) $transaction_id);
        }
    } catch (Throwable $e) {
        // never block gift send
    }

    if (!empty($room_id)) {
        require_once __DIR__ . '/api_cache_helper.php';
        api_cache_room_seat_bust((int) $room_id);
    }

    $responseData = [
        "transaction_id" => $transaction_id,
        "sender_id" => $sender_id,
        "receiver_id" => $receiver_id,
        "gift_id" => $gift_id,
        "gift_name" => $gift['gift_name'],
        "quantity" => $quantity,
        "unit_price" => $unit_gift_price ?? $gift_price,
        "gift_price" => $gift_price,
        "gift_value" => $gift_price,
        "total_price" => $gift_price,
        "receiver_coins" => $receiver_diamonds,
        "coin_type" => $coin_type,
        "room_id" => $room_id,
        "seat_number" => $seat_number,
        "diamonds_received" => $receiver_diamonds,
        "receiver_diamond_coins_received" => $receiver_diamonds,
        "receiver_receiving_value" => $receiver_receiving_value,
        "gold_return_bonus" => $gold_return_bonus,
        "gold_return_rate" => $gold_return_rate_label,
        "sender_balance" => $sender_balance,
        "receiver_balance" => $receiver_balance,
        "gift_message" => $gift_message_text ?? '',
        "timestamp" => date("Y-m-d H:i:s")
    ];
    if (is_array($cpGiftFlow ?? null) && !empty($cpGiftFlow['ok'])) {
        $responseData['cp_gift_flow'] = $cpGiftFlow;
        if (!empty($cpGiftFlow['request_id'])) {
            $responseData['request_id'] = $cpGiftFlow['request_id'];
        }
    }

    $response_json = json_encode([
        "status" => "success",
        "message" => "Gift sent successfully",
        "data" => $responseData
    ]);

    // Send response to unblock the caller (e.g. seat_websocket.php cURL)
    echo $response_json;
    if (function_exists('fastcgi_finish_request')) {
        session_write_close();
        fastcgi_finish_request();
    }

    // ✅ WebSocket broadcast happens in the background now, avoiding deadlocks!
    require_once __DIR__ . '/websocket_push_helper.php';
    $roomIdPush = (int) ($room_id ?? 0);
    try {
        if ($roomIdPush > 0 && function_exists('ws_push_room_gift_fx')) {
            ws_push_room_gift_fx([
                ['event' => 'gift:sent', 'data' => $giftNotify, 'room_id' => $roomIdPush],
            ], $roomIdPush);
        } else {
            realtime_notify('gift:sent', $giftNotify, 'gifts');
        }
        if ($roomIdPush > 0 && (!function_exists('ws_gift_fx_mirror_to_rooms') || ws_gift_fx_mirror_to_rooms())) {
            realtime_notify('room:gift', [
                'room_id' => $roomIdPush,
                'sender_id' => $sender_id,
                'sender_name' => $giftNotify['sender_name'] ?? '',
                'sender_avatar' => $giftNotify['sender_avatar'] ?? '',
                'receiver_id' => $receiver_id,
                'receiver_name' => $giftNotify['receiver_name'] ?? '',
                'receiver_avatar' => $giftNotify['receiver_avatar'] ?? '',
                'gift_id' => $gift_id,
                'gift_name' => $gift['gift_name'],
                'gift_image' => $giftNotify['gift_image'] ?? '',
                'quantity' => $giftNotify['quantity'] ?? $quantity,
                'seat_number' => $giftNotify['seat_number'] ?? null,
                'receiver_seat_numbers' => $giftNotify['receiver_seat_numbers'] ?? [],
            ], 'rooms');
        }
    } catch (Throwable $e) {}
} catch (Throwable $e) {
    if (isset($conn) && $conn instanceof mysqli) {
        @$conn->rollback();
    }
    echo json_encode([
        "status" => "error", 
        "message" => "Gift sending failed: " . $e->getMessage()
    ]);
}
?>