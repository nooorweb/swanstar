<?php

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/broadcast_message_helper.php';
require_once __DIR__ . '/user_exchange_helper.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

$content_type = $_SERVER['CONTENT_TYPE'] ?? '';
$raw_input = file_get_contents('php://input');
$json_input = null;

if (strpos($content_type, 'application/json') !== false || strpos($content_type, 'text/json') !== false) {
    if (!empty($raw_input)) {
        $json_input = json_decode($raw_input, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $json_input = null;
        }
    }
}

function getParam($key, $default = null)
{
    global $json_input;
    if ($json_input !== null && isset($json_input[$key])) {
        return $json_input[$key];
    }
    return $_POST[$key] ?? $_GET[$key] ?? $default;
}

broadcast_message_ensure_schema($conn);

$user_id = (int) getParam('user_id', 0);
$message = trim((string) getParam('message', ''));
$inputCountry = trim((string) (getParam('country', '') ?: getParam('sender_country', '')));
$inputCountryCode = trim((string) getParam('country_code', ''));
$roomId = (int) getParam('room_id', 0);

if ($user_id <= 0 || $message === '') {
    echo json_encode([
        'status' => 'error',
        'message' => 'Missing required parameters: user_id and message',
    ]);
    exit;
}

// Prevent lucky bag trigger in mobile client
if (stripos($message, 'lucky bag') !== false) {
    $message = str_ireplace('lucky bag', 'gift bag', $message);
}

user_feature_block_exit_if($conn, $user_id, 'wallet');

if (mb_strlen($message) > 500) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Broadcast message is too long. Maximum 500 characters allowed.',
    ]);
    exit;
}

try {
    $conn->begin_transaction();
    $validationError = null;

    $userStmt = $conn->prepare("
        SELECT id, username, name, profile_url, country
        FROM users
        WHERE id = ?
        LIMIT 1
    ");
    $userStmt->bind_param('i', $user_id);
    $userStmt->execute();
    $userResult = $userStmt->get_result();
    if ($userResult->num_rows === 0) {
        throw new Exception('User not found');
    }
    $user = $userResult->fetch_assoc();
    $userStmt->close();

    require_once __DIR__ . '/room_country_helper.php';
    if ($inputCountry === '' && $inputCountryCode === '') {
        $inputCountry = trim((string) ($user['country'] ?? ''));
    }

    $resolvedCountry = '';
    $resolvedCountryCode = '';
    if ($inputCountry !== '') {
        $resolvedCountry = room_normalize_country($inputCountry) ?: $inputCountry;
        $resolvedCountryCode = $inputCountryCode !== '' ? strtoupper($inputCountryCode) : room_country_match_key($resolvedCountry);
    } elseif ($inputCountryCode !== '') {
        $resolvedCountryCode = strtoupper($inputCountryCode);
        $resolvedCountry = room_normalize_country($resolvedCountryCode) ?: $resolvedCountryCode;
    }

    if (($resolvedCountry === '' || $resolvedCountryCode === '') && room_app_requires_country_filter()) {
        $resolvedCountry = 'Pakistan';
        $resolvedCountryCode = 'PK';
    }

    $coinsStmt = $conn->prepare("SELECT gold_coins FROM user_coins WHERE user_id = ? FOR UPDATE");
    $coinsStmt->bind_param('i', $user_id);
    $coinsStmt->execute();
    $coinsResult = $coinsStmt->get_result();
    if ($coinsResult->num_rows === 0) {
        $createCoins = $conn->prepare("
            INSERT INTO user_coins (user_id, gold_coins, diamond_coins)
            VALUES (?, 0, 0)
        ");
        $createCoins->bind_param('i', $user_id);
        $createCoins->execute();
        $createCoins->close();
        $currentCoins = 0.0;
    } else {
        $currentCoins = (float) (($coinsResult->fetch_assoc()['gold_coins'] ?? 0));
    }
    $coinsStmt->close();

    $validation = broadcast_message_validate_can_send($conn, $user_id, false, $currentCoins);
    if (!$validation['can_send']) {
        $validationError = $validation;
        throw new Exception($validation['message']);
    }

    $deduction = (float) $validation['required_coins'];
    broadcast_message_deduct_coins($conn, $user_id, $deduction);

    $insertStmt = $conn->prepare("
        INSERT INTO broadcast_messages (
            user_id, message, coins_deducted, sender_username, sender_name, sender_profile_url, country, country_code, room_id, status
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')
    ");
    $senderUsername = (string) ($user['username'] ?? '');
    $senderName = (string) ($user['name'] ?? '');
    $senderProfileUrl = (string) ($user['profile_url'] ?? '');
    $insertStmt->bind_param('isdsssssi', $user_id, $message, $deduction, $senderUsername, $senderName, $senderProfileUrl, $resolvedCountry, $resolvedCountryCode, $roomId);
    $insertStmt->execute();
    $broadcastId = (int) $insertStmt->insert_id;
    $insertStmt->close();

    $remainingCoinsStmt = $conn->prepare("SELECT gold_coins FROM user_coins WHERE user_id = ? LIMIT 1");
    $remainingCoinsStmt->bind_param('i', $user_id);
    $remainingCoinsStmt->execute();
    $remainingCoinsResult = $remainingCoinsStmt->get_result();
    $remainingCoins = 0.0;
    if ($remainingCoinsResult->num_rows > 0) {
        $remainingCoins = (float) (($remainingCoinsResult->fetch_assoc()['gold_coins'] ?? 0));
    }
    $remainingCoinsStmt->close();

    $conn->commit();

    $messageRowStmt = $conn->prepare("
        SELECT
            bm.*,
            COALESCE(NULLIF(u.username, ''), bm.sender_username, '') AS resolved_username,
            COALESCE(NULLIF(u.name, ''), bm.sender_name, '') AS resolved_name,
            COALESCE(NULLIF(u.profile_url, ''), bm.sender_profile_url, '') AS resolved_profile_url,
            COALESCE(NULLIF(bm.country, ''), NULLIF(u.country, ''), '') AS resolved_country,
            COALESCE(NULLIF(bm.country_code, ''), '') AS resolved_country_code
        FROM broadcast_messages bm
        LEFT JOIN users u ON u.id = bm.user_id
        WHERE bm.id = ?
        LIMIT 1
    ");
    $messageRowStmt->bind_param('i', $broadcastId);
    $messageRowStmt->execute();
    $messageRow = $messageRowStmt->get_result()->fetch_assoc();
    $messageRowStmt->close();
    $broadcastPayload = broadcast_message_build_payload($messageRow ?: []);

    $pushResult = broadcast_message_push_global_flying($broadcastPayload, $resolvedCountry, $resolvedCountryCode);

    echo json_encode([
        'status' => 'success',
        'message' => 'Broadcast message sent successfully',
        'data' => [
            'broadcast' => $broadcastPayload,
            'coins_deducted' => $deduction,
            'remaining_coins' => $remainingCoins,
            'socket_broadcasted' => $pushResult['any'],
            'socket_targets' => [
                'rooms' => $pushResult['rooms'],
                'gifts' => $pushResult['gifts'],
                'seats' => $pushResult['seats'],
            ],
        ],
    ], JSON_PRETTY_PRINT);
} catch (Exception $e) {
    @$conn->rollback();

    $errorResponse = [
        'status' => 'error',
        'message' => $e->getMessage(),
    ];

    if (!empty($validationError) && is_array($validationError)) {
        $errorResponse['error_code'] = $validationError['error_code'];
        $errorResponse['data'] = [
            'required_coins' => $validationError['required_coins'],
            'available_coins' => $validationError['available_coins'],
        ];
    }

    echo json_encode($errorResponse);
}

$conn->close();
